<?php

namespace App\Services\GestionHumana;

use App\Models\EmployeeFichaEmploymentPeriod;
use App\Models\EmployeeFichaProfile;
use App\Models\PersonalRequisitionFichaEntry;
use Illuminate\Support\Collection;

/**
 * Detecta y repara vínculos laborales duplicados o inconsistentes.
 *
 * Reglas: solo un periodo `activo` por empleado; un periodo `activo` no puede convivir
 * con un perfil `desvinculado`; no puede haber dos periodos con la misma requisición
 * ni con la misma fecha de ingreso.
 */
class EmployeeFichaEmploymentPeriodAuditService
{
    /**
     * @return array{
     *     multiple_active: list<array<string, mixed>>,
     *     active_with_desvinculado_profile: list<array<string, mixed>>,
     *     duplicate_sequence: list<array<string, mixed>>,
     *     duplicate_linkage: list<array<string, mixed>>
     * }
     */
    public function findIssues(): array
    {
        return [
            'multiple_active' => $this->multipleActivePeriods(),
            'active_with_desvinculado_profile' => $this->activePeriodsWithDesvinculadoProfile(),
            'duplicate_sequence' => $this->duplicateSequences(),
            'duplicate_linkage' => $this->duplicateLinkages(),
        ];
    }

    /**
     * Repara el caso sin pérdida de datos de desvinculación:
     *
     * - Vínculo `activo` duplicado de un periodo cerrado (misma fecha de ingreso / misma
     *   requisición) y sin seguimiento: se elimina la fila duplicada.
     * - Vínculo `activo` único de un perfil `desvinculado` (legado): se **cierra** con la
     *   fecha de retiro del perfil, sin borrar nada.
     *
     * @return array{
     *     removed: list<int>,
     *     closed: list<int>,
     *     skipped: list<array<string, mixed>>
     * }
     */
    public function fixGhostActivePeriods(bool $dryRun = true, int $userId = 0): array
    {
        $removed = [];
        $closed = [];
        $skipped = [];

        /** @var Collection<int, array<string, mixed>> $issues */
        $issues = collect($this->activePeriodsWithDesvinculadoProfile());

        foreach ($issues as $issue) {
            $periodId = (int) $issue['period_id'];
            $period = EmployeeFichaEmploymentPeriod::query()->with('fichaEntry.profile')->find($periodId);

            if ($period === null) {
                continue;
            }

            $closedSibling = EmployeeFichaEmploymentPeriod::query()
                ->where('personal_requisition_ficha_entry_id', $period->personal_requisition_ficha_entry_id)
                ->where('id', '!=', $period->id)
                ->where('status', EmployeeFichaEmploymentPeriod::STATUS_CERRADO)
                ->orderByDesc('sequence')
                ->first();

            // Sin cierre de respaldo: el vínculo es el único registro; se cierra, no se borra.
            if ($closedSibling === null) {
                if (! $dryRun) {
                    $this->closeUsingProfile($period, $userId);
                }

                $closed[] = $periodId;

                continue;
            }

            $sameLinkage = $this->shareLinkage($period, $closedSibling);

            // Herramienta de diagnóstico: solo se elimina el duplicado real, nunca un
            // vínculo posterior con fecha de ingreso distinta ni uno con seguimiento.
            if (! $sameLinkage || $period->terminationFollowup()->exists()) {
                $skipped[] = [
                    'period_id' => $periodId,
                    'reason' => $sameLinkage ? 'tiene_seguimiento' : 'fecha_ingreso_distinta',
                ];

                continue;
            }

            if (! $dryRun) {
                $period->delete();
            }

            $removed[] = $periodId;
        }

        return ['removed' => $removed, 'closed' => $closed, 'skipped' => $skipped];
    }

    private function shareLinkage(
        EmployeeFichaEmploymentPeriod $period,
        EmployeeFichaEmploymentPeriod $sibling,
    ): bool {
        if ($period->personal_requisition_id !== null
            && (int) $period->personal_requisition_id === (int) $sibling->personal_requisition_id) {
            return true;
        }

        $periodHire = $period->hire_date?->toDateString();
        $siblingHire = $sibling->hire_date?->toDateString();

        return $periodHire !== null && $periodHire === $siblingHire;
    }

    private function closeUsingProfile(EmployeeFichaEmploymentPeriod $period, int $userId): void
    {
        $profile = $period->fichaEntry?->profile;
        $terminationDate = $profile?->termination_date?->toDateString() ?? now()->toDateString();
        $closedBy = $userId > 0 ? $userId : (int) ($period->opened_by ?? 1);

        $period->fill([
            'status' => EmployeeFichaEmploymentPeriod::STATUS_CERRADO,
            'closed_by' => $closedBy ?: 1,
            'termination_date' => $terminationDate,
            'last_work_day' => $terminationDate,
        ])->save();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function multipleActivePeriods(): array
    {
        $rows = EmployeeFichaEmploymentPeriod::query()
            ->selectRaw('personal_requisition_ficha_entry_id, COUNT(*) as total')
            ->where('status', EmployeeFichaEmploymentPeriod::STATUS_ACTIVO)
            ->groupBy('personal_requisition_ficha_entry_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        return $rows->map(fn ($row): array => [
            'entry_id' => (int) $row->personal_requisition_ficha_entry_id,
            'active_periods' => (int) $row->total,
            'document_number' => $this->documentForEntry((int) $row->personal_requisition_ficha_entry_id),
        ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activePeriodsWithDesvinculadoProfile(): array
    {
        $periods = EmployeeFichaEmploymentPeriod::query()
            ->with('fichaEntry.profile')
            ->where('status', EmployeeFichaEmploymentPeriod::STATUS_ACTIVO)
            ->orderBy('personal_requisition_ficha_entry_id')
            ->get();

        return $periods
            ->filter(fn (EmployeeFichaEmploymentPeriod $period): bool => $period->fichaEntry?->profile?->employment_status
                === EmployeeFichaProfile::STATUS_DESVINCULADO)
            ->map(fn (EmployeeFichaEmploymentPeriod $period): array => [
                'entry_id' => (int) $period->personal_requisition_ficha_entry_id,
                'period_id' => (int) $period->id,
                'sequence' => (int) $period->sequence,
                'hire_date' => $period->hire_date?->toDateString(),
                'position_name' => $period->position_name,
                'document_number' => $this->documentForEntry((int) $period->personal_requisition_ficha_entry_id),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function duplicateSequences(): array
    {
        $rows = EmployeeFichaEmploymentPeriod::query()
            ->selectRaw('personal_requisition_ficha_entry_id, sequence, COUNT(*) as total')
            ->groupBy('personal_requisition_ficha_entry_id', 'sequence')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        return $rows->map(fn ($row): array => [
            'entry_id' => (int) $row->personal_requisition_ficha_entry_id,
            'sequence' => (int) $row->sequence,
            'total' => (int) $row->total,
            'document_number' => $this->documentForEntry((int) $row->personal_requisition_ficha_entry_id),
        ])->all();
    }

    /**
     * Pares de periodos del mismo empleado que comparten requisición o fecha de ingreso.
     *
     * @return list<array<string, mixed>>
     */
    private function duplicateLinkages(): array
    {
        $periods = EmployeeFichaEmploymentPeriod::query()
            ->orderBy('personal_requisition_ficha_entry_id')
            ->orderBy('sequence')
            ->get();

        $duplicates = [];

        foreach ($periods->groupBy('personal_requisition_ficha_entry_id') as $entryId => $group) {
            $byRequisition = [];
            $byHireDate = [];

            foreach ($group as $period) {
                $requisitionId = $period->personal_requisition_id;
                $hireDate = $period->hire_date?->toDateString();

                if ($requisitionId !== null && isset($byRequisition[$requisitionId])) {
                    $duplicates[] = [
                        'entry_id' => (int) $entryId,
                        'rule' => 'misma_requisicion',
                        'period_ids' => [(int) $byRequisition[$requisitionId], (int) $period->id],
                        'document_number' => $this->documentForEntry((int) $entryId),
                    ];
                }

                if ($hireDate !== null && isset($byHireDate[$hireDate])) {
                    $duplicates[] = [
                        'entry_id' => (int) $entryId,
                        'rule' => 'misma_fecha_ingreso',
                        'period_ids' => [(int) $byHireDate[$hireDate], (int) $period->id],
                        'document_number' => $this->documentForEntry((int) $entryId),
                    ];
                }

                $byRequisition[$requisitionId] = $period->id;
                $byHireDate[$hireDate] = $period->id;
            }
        }

        return $duplicates;
    }

    private function documentForEntry(int $entryId): ?string
    {
        return PersonalRequisitionFichaEntry::query()->whereKey($entryId)->value('hired_document');
    }
}
