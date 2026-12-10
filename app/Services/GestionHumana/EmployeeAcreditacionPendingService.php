<?php

namespace App\Services\GestionHumana;

use App\Models\AcreditacionAcreditado;
use App\Models\EmployeeAcreditacionPending;
use App\Models\EmployeeFichaProfile;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EmployeeAcreditacionPendingService
{
    public function __construct(
        private readonly AcreditacionesAuditLogService $auditLogService,
        private readonly EmployeeOperationalGate $operationalGate,
    ) {}

    /**
     * @param  array{
     *     document_number: string,
     *     full_name?: string|null,
     *     employee_ficha_profile_id?: int|null,
     *     personal_requisition_ficha_entry_id?: int|null,
     *     enqueued_by?: int|null,
     * }  $data
     */
    public function enqueueIfEligible(array $data): ?EmployeeAcreditacionPending
    {
        $documentNumber = trim((string) ($data['document_number'] ?? ''));

        if ($documentNumber === '') {
            return null;
        }

        return DB::transaction(function () use ($documentNumber, $data): ?EmployeeAcreditacionPending {
            if ($this->hasAcreditacionHistory($documentNumber)) {
                return null;
            }

            $existingClosed = EmployeeAcreditacionPending::query()
                ->forDocumentNumber($documentNumber)
                ->whereIn('status', [
                    EmployeeAcreditacionPending::STATUS_OMITTED,
                    EmployeeAcreditacionPending::STATUS_RESOLVED,
                ])
                ->lockForUpdate()
                ->exists();

            if ($existingClosed) {
                return null;
            }

            $profile = $this->resolveProfileForEnqueue($documentNumber, $data);

            $existingPending = EmployeeAcreditacionPending::query()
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

            $pending = EmployeeAcreditacionPending::query()->create([
                'document_number' => $documentNumber,
                'full_name' => $fullName !== '' ? $fullName : null,
                'employee_ficha_profile_id' => $profile?->id
                    ?? (($profileId !== null && $profileId > 0) ? $profileId : null),
                'personal_requisition_ficha_entry_id' => isset($data['personal_requisition_ficha_entry_id'])
                    ? (int) $data['personal_requisition_ficha_entry_id']
                    : ($profile?->personal_requisition_ficha_entry_id),
                'status' => EmployeeAcreditacionPending::STATUS_PENDING,
                'enqueued_at' => now(),
                'enqueued_by' => $data['enqueued_by'] ?? null,
            ]);

            $this->auditLogService->logEvent(
                eventType: 'employee_acreditacion_pending',
                action: 'enqueue',
                metadata: [
                    'employee_acreditacion_pending_id' => $pending->id,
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
        ?AcreditacionAcreditado $acreditado = null,
        ?int $userId = null,
    ): ?EmployeeAcreditacionPending {
        $documentNumber = trim($documentNumber);

        if ($documentNumber === '') {
            return null;
        }

        return DB::transaction(function () use ($documentNumber, $acreditado, $userId): ?EmployeeAcreditacionPending {
            $pending = EmployeeAcreditacionPending::query()
                ->forDocumentNumber($documentNumber)
                ->pending()
                ->lockForUpdate()
                ->first();

            if ($pending === null) {
                return null;
            }

            $pending->update([
                'status' => EmployeeAcreditacionPending::STATUS_RESOLVED,
                'resolved_at' => now(),
                'resolved_by' => $userId,
                'resolved_via' => EmployeeAcreditacionPending::RESOLVED_VIA_FIRST_ACREDITADO,
                'acreditacion_acreditado_id' => $acreditado?->id,
            ]);

            $this->auditLogService->logEvent(
                eventType: 'employee_acreditacion_pending',
                action: 'resolve',
                metadata: [
                    'employee_acreditacion_pending_id' => $pending->id,
                    'document_number' => $pending->document_number,
                    'acreditacion_acreditado_id' => $acreditado?->id,
                    'resolved_via' => EmployeeAcreditacionPending::RESOLVED_VIA_FIRST_ACREDITADO,
                ],
                model: $pending->fresh(),
                userId: $userId,
            );

            return $pending->fresh();
        });
    }

    public function omit(
        EmployeeAcreditacionPending $pending,
        ?string $reason = null,
        ?int $userId = null,
    ): EmployeeAcreditacionPending {
        if ($pending->status !== EmployeeAcreditacionPending::STATUS_PENDING) {
            return $pending;
        }

        return DB::transaction(function () use ($pending, $reason, $userId): EmployeeAcreditacionPending {
            $locked = EmployeeAcreditacionPending::query()
                ->whereKey($pending->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== EmployeeAcreditacionPending::STATUS_PENDING) {
                return $locked;
            }

            $omitReason = $reason !== null ? trim($reason) : null;
            if ($omitReason === '') {
                $omitReason = null;
            }

            $locked->update([
                'status' => EmployeeAcreditacionPending::STATUS_OMITTED,
                'omitted_at' => now(),
                'omitted_by' => $userId,
                'omit_reason' => $omitReason,
            ]);

            EmployeeFichaProfile::query()
                ->where('document_number', $locked->document_number)
                ->update(['requires_acreditacion' => false]);

            $this->auditLogService->logEvent(
                eventType: 'employee_acreditacion_pending',
                action: 'omit',
                reason: $omitReason,
                metadata: [
                    'employee_acreditacion_pending_id' => $locked->id,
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
        $query = EmployeeAcreditacionPending::query()->pendingWithActiveProfile();
        // Con el parámetro activo, solo cuenta personas ya en ficha.
        $this->operationalGate->applyToQueueQuery($query);

        return $query->count();
    }

    /**
     * @return Collection<int, EmployeeAcreditacionPending>
     */
    public function listPendingActivos(): Collection
    {
        $query = EmployeeAcreditacionPending::query()->pendingWithActiveProfile();
        // Con el parámetro activo, solo lista personas ya en ficha.
        $this->operationalGate->applyToQueueQuery($query);

        return $query
            ->with(['employeeFichaProfile:id,document_number,full_name,employment_status,position_name'])
            ->orderByDesc('enqueued_at')
            ->orderByDesc('id')
            ->get();
    }

    public function hasAcreditacionHistory(string $documentNumber): bool
    {
        return AcreditacionAcreditado::query()
            ->where('document_number', trim($documentNumber))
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
            $pendings = EmployeeAcreditacionPending::query()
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
                    eventType: 'employee_acreditacion_pending',
                    action: 'discard_hired_rollback',
                    metadata: [
                        'employee_acreditacion_pending_id' => $duplicateId,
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
        EmployeeAcreditacionPending $pending,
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
