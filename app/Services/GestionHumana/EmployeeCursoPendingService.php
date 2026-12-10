<?php

namespace App\Services\GestionHumana;

use App\Models\EmployeeCurso;
use App\Models\EmployeeCursoPending;
use App\Models\EmployeeFichaProfile;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EmployeeCursoPendingService
{
    public function __construct(
        private readonly CursosAuditLogService $auditLogService,
        private readonly EmployeeOperationalGate $operationalGate,
    ) {}

    /**
     * Encola si es elegible (uso futuro T2 / hooks Ficha). Idempotente.
     *
     * @param  array{
     *     document_number: string,
     *     full_name?: string|null,
     *     employee_ficha_profile_id?: int|null,
     *     personal_requisition_ficha_entry_id?: int|null,
     *     enqueued_by?: int|null,
     * }  $data
     */
    public function enqueueIfEligible(array $data): ?EmployeeCursoPending
    {
        $documentNumber = trim((string) ($data['document_number'] ?? ''));

        if ($documentNumber === '') {
            return null;
        }

        return DB::transaction(function () use ($documentNumber, $data): ?EmployeeCursoPending {
            if ($this->hasCursoHistory($documentNumber)) {
                return null;
            }

            $existingClosed = EmployeeCursoPending::query()
                ->forDocumentNumber($documentNumber)
                ->whereIn('status', [
                    EmployeeCursoPending::STATUS_OMITTED,
                    EmployeeCursoPending::STATUS_RESOLVED,
                ])
                ->lockForUpdate()
                ->exists();

            if ($existingClosed) {
                return null;
            }

            $profile = $this->resolveProfileForEnqueue($documentNumber, $data);

            $existingPending = EmployeeCursoPending::query()
                ->forDocumentNumber($documentNumber)
                ->pending()
                ->lockForUpdate()
                ->first();

            if ($existingPending !== null) {
                $this->syncPendingRowFromEnqueuePayload($existingPending, $data, $profile);

                return $existingPending->fresh();
            }

            if ($profile !== null && $profile->employment_status !== EmployeeFichaProfile::STATUS_ACTIVO) {
                return null;
            }

            $profileId = isset($data['employee_ficha_profile_id'])
                ? (int) $data['employee_ficha_profile_id']
                : null;

            $fullName = trim((string) ($data['full_name'] ?? ''));
            if ($fullName === '' && $profile !== null) {
                $fullName = (string) ($profile->full_name ?? '');
            }

            $pending = EmployeeCursoPending::query()->create([
                'document_number' => $documentNumber,
                'full_name' => $fullName !== '' ? $fullName : null,
                'employee_ficha_profile_id' => $profile?->id
                    ?? (($profileId !== null && $profileId > 0) ? $profileId : null),
                'personal_requisition_ficha_entry_id' => isset($data['personal_requisition_ficha_entry_id'])
                    ? (int) $data['personal_requisition_ficha_entry_id']
                    : ($profile?->personal_requisition_ficha_entry_id),
                'status' => EmployeeCursoPending::STATUS_PENDING,
                'enqueued_at' => now(),
                'enqueued_by' => $data['enqueued_by'] ?? null,
            ]);

            $this->auditLogService->logEvent(
                eventType: 'employee_curso_pending',
                action: 'enqueue',
                metadata: [
                    'employee_curso_pending_id' => $pending->id,
                    'document_number' => $pending->document_number,
                ],
                model: $pending,
                userId: isset($data['enqueued_by']) ? (int) $data['enqueued_by'] : null,
            );

            return $pending;
        });
    }

    public function resolveByDocument(
        string $documentNumber,
        ?EmployeeCurso $curso = null,
        ?int $userId = null,
    ): ?EmployeeCursoPending {
        $documentNumber = trim($documentNumber);

        if ($documentNumber === '') {
            return null;
        }

        return DB::transaction(function () use ($documentNumber, $curso, $userId): ?EmployeeCursoPending {
            $pending = EmployeeCursoPending::query()
                ->forDocumentNumber($documentNumber)
                ->pending()
                ->lockForUpdate()
                ->first();

            if ($pending === null) {
                return null;
            }

            $pending->update([
                'status' => EmployeeCursoPending::STATUS_RESOLVED,
                'resolved_at' => now(),
                'resolved_by' => $userId,
                'resolved_via' => EmployeeCursoPending::RESOLVED_VIA_FIRST_CURSO,
                'employee_curso_id' => $curso?->id,
            ]);

            $this->auditLogService->logEvent(
                eventType: 'employee_curso_pending',
                action: 'resolve',
                metadata: [
                    'employee_curso_pending_id' => $pending->id,
                    'document_number' => $pending->document_number,
                    'employee_curso_id' => $curso?->id,
                    'resolved_via' => EmployeeCursoPending::RESOLVED_VIA_FIRST_CURSO,
                ],
                model: $pending->fresh(),
                userId: $userId,
            );

            return $pending->fresh();
        });
    }

    public function omit(
        EmployeeCursoPending $pending,
        ?string $reason = null,
        ?int $userId = null,
    ): EmployeeCursoPending {
        if ($pending->status !== EmployeeCursoPending::STATUS_PENDING) {
            return $pending;
        }

        return DB::transaction(function () use ($pending, $reason, $userId): EmployeeCursoPending {
            $locked = EmployeeCursoPending::query()
                ->whereKey($pending->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== EmployeeCursoPending::STATUS_PENDING) {
                return $locked;
            }

            $omitReason = $reason !== null ? trim($reason) : null;
            if ($omitReason === '') {
                $omitReason = null;
            }

            $locked->update([
                'status' => EmployeeCursoPending::STATUS_OMITTED,
                'omitted_at' => now(),
                'omitted_by' => $userId,
                'omit_reason' => $omitReason,
            ]);

            EmployeeFichaProfile::query()
                ->where('document_number', $locked->document_number)
                ->update(['requires_courses' => false]);

            $this->auditLogService->logEvent(
                eventType: 'employee_curso_pending',
                action: 'omit',
                reason: $omitReason,
                metadata: [
                    'employee_curso_pending_id' => $locked->id,
                    'document_number' => $locked->document_number,
                ],
                model: $locked->fresh(),
                userId: $userId,
            );

            return $locked->fresh();
        });
    }

    public function countPendingActivos(): int
    {
        $query = EmployeeCursoPending::query()->pendingWithActiveProfile();
        // Con el parámetro activo, solo cuenta personas ya en ficha.
        $this->operationalGate->applyToQueueQuery($query);

        return $query->count();
    }

    /**
     * @return Collection<int, EmployeeCursoPending>
     */
    public function listPendingActivos(): Collection
    {
        $query = EmployeeCursoPending::query()->pendingWithActiveProfile();
        // Con el parámetro activo, solo lista personas ya en ficha.
        $this->operationalGate->applyToQueueQuery($query);

        return $query
            ->with(['employeeFichaProfile:id,document_number,full_name,employment_status,position_name'])
            ->orderByDesc('enqueued_at')
            ->orderByDesc('id')
            ->get();
    }

    public function hasCursoHistory(string $documentNumber): bool
    {
        return EmployeeCurso::query()
            ->forDocumentNumber(trim($documentNumber))
            ->exists();
    }

    /**
     * Tras corregir Contratado en la RQ: alinea filas abiertas de esta entrada/perfil.
     *
     * @return int Filas pending conservadas (0 o 1)
     */
    public function realignOpenPendingsForFichaEntry(
        int $personalRequisitionFichaEntryId,
        int $employeeFichaProfileId,
        string $documentNumber,
        ?string $fullName,
        ?int $userId = null,
    ): int {
        $documentNumber = trim($documentNumber);
        if ($documentNumber === '') {
            return 0;
        }

        return (int) DB::transaction(function () use (
            $personalRequisitionFichaEntryId,
            $employeeFichaProfileId,
            $documentNumber,
            $fullName,
            $userId,
        ): int {
            $pendings = EmployeeCursoPending::query()
                ->pending()
                ->where(function ($query) use ($personalRequisitionFichaEntryId, $employeeFichaProfileId): void {
                    $query->where('personal_requisition_ficha_entry_id', $personalRequisitionFichaEntryId)
                        ->orWhere('employee_ficha_profile_id', $employeeFichaProfileId);
                })
                ->lockForUpdate()
                ->orderByDesc('id')
                ->get();

            if ($pendings->isEmpty()) {
                return 0;
            }

            $keeper = $pendings->first();
            $keeper->update([
                'document_number' => $documentNumber,
                'full_name' => $fullName !== '' && $fullName !== null ? $fullName : $keeper->full_name,
                'employee_ficha_profile_id' => $employeeFichaProfileId,
                'personal_requisition_ficha_entry_id' => $personalRequisitionFichaEntryId,
            ]);

            foreach ($pendings->skip(1) as $duplicate) {
                $duplicateId = $duplicate->id;
                $duplicateDocument = $duplicate->document_number;
                $duplicate->delete();

                $this->auditLogService->logEvent(
                    eventType: 'employee_curso_pending',
                    action: 'discard_hired_rollback',
                    metadata: [
                        'employee_curso_pending_id' => $duplicateId,
                        'document_number' => $duplicateDocument,
                        'reason' => 'requisicion_datos_contratado_corregidos',
                    ],
                    userId: $userId,
                );
            }

            return 1;
        });
    }

    /**
     * @param  array{
     *     employee_ficha_profile_id?: int|null,
     * }  $data
     */
    private function resolveProfileForEnqueue(string $documentNumber, array $data): ?EmployeeFichaProfile
    {
        $profileId = isset($data['employee_ficha_profile_id'])
            ? (int) $data['employee_ficha_profile_id']
            : null;

        if ($profileId !== null && $profileId > 0) {
            $profile = EmployeeFichaProfile::query()->find($profileId);
            if ($profile !== null) {
                return $profile;
            }
        }

        return EmployeeFichaProfile::query()
            ->where('document_number', $documentNumber)
            ->first();
    }

    /**
     * @param  array{
     *     document_number?: string,
     *     full_name?: string|null,
     *     employee_ficha_profile_id?: int|null,
     *     personal_requisition_ficha_entry_id?: int|null,
     * }  $data
     */
    private function syncPendingRowFromEnqueuePayload(
        EmployeeCursoPending $pending,
        array $data,
        ?EmployeeFichaProfile $profile,
    ): void {
        $fullName = trim((string) ($data['full_name'] ?? ''));
        if ($fullName === '' && $profile !== null) {
            $fullName = trim((string) ($profile->full_name ?? ''));
        }

        $updates = [];

        if ($fullName !== '') {
            $updates['full_name'] = $fullName;
        }

        if (isset($data['employee_ficha_profile_id']) && (int) $data['employee_ficha_profile_id'] > 0) {
            $updates['employee_ficha_profile_id'] = (int) $data['employee_ficha_profile_id'];
        }

        if (isset($data['personal_requisition_ficha_entry_id']) && (int) $data['personal_requisition_ficha_entry_id'] > 0) {
            $updates['personal_requisition_ficha_entry_id'] = (int) $data['personal_requisition_ficha_entry_id'];
        }

        if ($updates !== []) {
            $pending->update($updates);
        }
    }
}
