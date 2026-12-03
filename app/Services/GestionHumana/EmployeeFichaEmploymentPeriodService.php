<?php

namespace App\Services\GestionHumana;

use App\Models\EmployeeFichaEmploymentPeriod;
use App\Models\EmployeeFichaProfile;
use App\Models\PayrollCatalogItem;
use App\Models\PersonalRequisitionFichaEntry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class EmployeeFichaEmploymentPeriodService
{
    /**
     * Abre el vínculo activo aplicando las reglas de unicidad del historial:
     *
     * 1. Si ya existe un periodo con la **misma requisición** o la **misma fecha de ingreso**
     *    (mismo empleado), se **actualiza** ese periodo en lugar de crear otro.
     * 2. Un periodo nuevo (`sequence` siguiente) solo se permite cuando hay un periodo
     *    cerrado con desvinculación y la fecha de ingreso es **posterior** a ese retiro.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function openPeriod(
        PersonalRequisitionFichaEntry $entry,
        array $attributes,
        int $userId,
        ?int $requisitionId = null,
    ): EmployeeFichaEmploymentPeriod {
        if ($this->activePeriod($entry) !== null) {
            throw ValidationException::withMessages([
                'employment_period' => 'El empleado ya tiene un vínculo laboral activo.',
            ]);
        }

        $payload = $this->periodAttributesFromProfileData($attributes);
        $requisitionId ??= $entry->personal_requisition_id;

        // Misma requisición o mismo día de ingreso: es el mismo contrato, se actualiza.
        $twin = $this->findPeriodMatchingLinkage($entry, $requisitionId, $payload['hire_date'] ?? null);

        if ($twin !== null) {
            // Un cierre formal (con seguimiento de desvinculación) no se reabre aquí:
            // exige revertir la desvinculación o registrar un reingreso con fecha posterior.
            if ($twin->status === EmployeeFichaEmploymentPeriod::STATUS_CERRADO
                && $twin->terminationFollowup()->exists()) {
                throw ValidationException::withMessages([
                    'employment_period' => 'Ya existe un vínculo desvinculado con esa requisición o fecha de ingreso. Para un reingreso, registre una fecha de ingreso posterior a la desvinculación.',
                ]);
            }

            $twin->fill([
                'personal_requisition_id' => $requisitionId ?? $twin->personal_requisition_id,
                'status' => EmployeeFichaEmploymentPeriod::STATUS_ACTIVO,
                'opened_by' => $userId,
                // Mismo contrato: el cierre previo (sin seguimiento) deja de aplicar.
                'termination_cause_code' => null,
                'termination_cause_name' => null,
                'is_rehireable' => null,
                'last_work_day' => null,
                'termination_date' => null,
                'termination_notes' => null,
                'termination_letter_type' => null,
                'termination_letter_path' => null,
                'closed_by' => null,
                ...$payload,
            ]);
            $twin->save();
            $this->syncCatalogNamesOnPeriod($twin);

            return $twin->fresh() ?? $twin;
        }

        $this->assertCanOpenNewPeriod($entry, $payload['hire_date'] ?? null);

        $sequence = (int) EmployeeFichaEmploymentPeriod::query()
            ->where('personal_requisition_ficha_entry_id', $entry->id)
            ->max('sequence') + 1;

        $period = EmployeeFichaEmploymentPeriod::query()->create([
            'personal_requisition_ficha_entry_id' => $entry->id,
            'personal_requisition_id' => $requisitionId,
            'sequence' => max(1, $sequence),
            'status' => EmployeeFichaEmploymentPeriod::STATUS_ACTIVO,
            'opened_by' => $userId,
            ...$payload,
        ]);

        $this->syncCatalogNamesOnPeriod($period);

        return $period->fresh();
    }

    /**
     * Periodo del empleado que representa el **mismo** vínculo: coincide en requisición
     * o en fecha de ingreso (comparación por día calendario).
     */
    public function findPeriodMatchingLinkage(
        PersonalRequisitionFichaEntry $entry,
        ?int $requisitionId,
        mixed $hireDate,
    ): ?EmployeeFichaEmploymentPeriod {
        $hireDay = $this->normalizeHireDay($hireDate);

        if ($requisitionId === null && $hireDay === null) {
            return null;
        }

        $periods = EmployeeFichaEmploymentPeriod::query()
            ->where('personal_requisition_ficha_entry_id', $entry->id)
            ->orderByDesc('sequence')
            ->get();

        foreach ($periods as $period) {
            if ($requisitionId !== null && (int) $period->personal_requisition_id === (int) $requisitionId) {
                return $period;
            }

            if ($hireDay !== null && $this->normalizeHireDay($period->hire_date) === $hireDay) {
                return $period;
            }
        }

        return null;
    }

    /**
     * Un periodo nuevo exige desvinculación previa y fecha de ingreso posterior a ese retiro.
     */
    private function assertCanOpenNewPeriod(PersonalRequisitionFichaEntry $entry, mixed $hireDate): void
    {
        $lastClosed = $this->latestClosedPeriod($entry);

        if ($lastClosed === null) {
            return;
        }

        $closedOn = $lastClosed->termination_date ?? $lastClosed->last_work_day;

        if ($closedOn === null) {
            return;
        }

        $hireDay = $this->normalizeHireDay($hireDate);

        if ($hireDay === null) {
            return;
        }

        if ($hireDay <= Carbon::parse($closedOn)->toDateString()) {
            throw ValidationException::withMessages([
                'employment_period' => 'La fecha de ingreso del nuevo vínculo debe ser posterior a la desvinculación del '.Carbon::parse($closedOn)->format('d/m/Y').'.',
            ]);
        }
    }

    private function normalizeHireDay(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $terminationData
     */
    public function closeActivePeriod(
        PersonalRequisitionFichaEntry $entry,
        array $terminationData,
        int $userId,
    ): EmployeeFichaEmploymentPeriod {
        $period = $this->activePeriod($entry);

        if ($period === null) {
            throw ValidationException::withMessages([
                'employment_period' => 'No hay un vinculo laboral activo para desvincular.',
            ]);
        }

        $causeCode = trim((string) ($terminationData['termination_cause_code'] ?? ''));
        $causeName = $causeCode !== ''
            ? PayrollCatalogItem::query()
                ->ofType('termination_cause')
                ->where('code', $causeCode)
                ->value('name')
            : null;

        // Masivos puede omitir rehire (null). Individual siempre envia bool required.
        if (array_key_exists('is_rehireable', $terminationData)) {
            $rawRehire = $terminationData['is_rehireable'];
            if ($rawRehire === null || $rawRehire === '') {
                $isRehireable = null;
            } elseif (is_bool($rawRehire)) {
                $isRehireable = $rawRehire;
            } else {
                $isRehireable = filter_var($rawRehire, FILTER_VALIDATE_BOOLEAN);
            }
        } else {
            $isRehireable = false;
        }

        $notes = $terminationData['termination_notes'] ?? null;
        if (is_string($notes) && trim($notes) === '') {
            $notes = null;
        }

        $period->fill([
            'status' => EmployeeFichaEmploymentPeriod::STATUS_CERRADO,
            'termination_cause_code' => $causeCode !== '' ? $causeCode : null,
            'termination_cause_name' => $causeName,
            'is_rehireable' => $isRehireable,
            'last_work_day' => $terminationData['last_work_day'] ?? null,
            'termination_date' => $terminationData['termination_date'] ?? null,
            'termination_notes' => $notes,
            'closed_by' => $userId,
        ]);
        $period->save();

        return $period->fresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function syncActivePeriodFromProfileAttributes(
        PersonalRequisitionFichaEntry $entry,
        array $attributes,
        int $userId,
    ): ?EmployeeFichaEmploymentPeriod {
        $period = $this->activePeriod($entry);

        if ($period === null) {
            // Guardar la ficha de un desvinculado no reabre vínculo: solo Desvincular→Revertir,
            // reingreso explícito o carta de contratación abren un periodo nuevo.
            if ($entry->moved_to_ficha_at === null || ! $this->attributesDescribeActiveLinkage($attributes)) {
                return null;
            }

            return $this->openPeriod($entry, $attributes, $userId);
        }

        // Solo se sincroniza el vínculo abierto; nunca se reabre uno cerrado desde aquí.
        if ($this->attributesDescribeActiveLinkage($attributes)) {
            $period->fill($this->periodAttributesFromProfileData($attributes));
            $period->save();
            $this->syncCatalogNamesOnPeriod($period);

            return $period->fresh();
        }

        return $period;
    }

    /**
     * Los atributos del perfil representan un vínculo vigente (activo y sin fecha de retiro).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function attributesDescribeActiveLinkage(array $attributes): bool
    {
        $status = $attributes['employment_status'] ?? EmployeeFichaProfile::STATUS_ACTIVO;

        if ($status === EmployeeFichaProfile::STATUS_DESVINCULADO) {
            return false;
        }

        $termination = $attributes['termination_date'] ?? null;

        return $termination === null || $termination === '';
    }

    /**
     * Abre el vínculo activo o, si ya existe, lo sincroniza con los datos del formulario.
     *
     * Caso real: la carta rápida de contratación desde **Pendientes** abre el periodo con
     * la entrada aún pendiente. Al mover luego a ficha, `openPeriod()` lanzaba
     * «El empleado ya tiene un vinculo laboral activo» y bloqueaba el guardado.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function openOrSyncActivePeriod(
        PersonalRequisitionFichaEntry $entry,
        array $attributes,
        int $userId,
        ?int $requisitionId = null,
    ): EmployeeFichaEmploymentPeriod {
        $period = $this->activePeriod($entry);

        if ($period === null) {
            return $this->openPeriod(
                $entry,
                $attributes,
                $userId,
                $requisitionId ?? $entry->personal_requisition_id,
            );
        }

        $period->fill($this->periodAttributesFromProfileData($attributes));
        $period->save();
        $this->syncCatalogNamesOnPeriod($period);

        return $period->fresh() ?? $period;
    }

    /**
     * Abre o actualiza el vínculo activo aunque el pendiente aún no esté en ficha
     * (carta rápida de contratación). No toca moved_to_ficha_at.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function openOrSyncPeriodForQuickLetter(
        PersonalRequisitionFichaEntry $entry,
        array $attributes,
        int $userId,
    ): EmployeeFichaEmploymentPeriod {
        return $this->openOrSyncActivePeriod($entry, $attributes, $userId);
    }

    /**
     * Vínculo transitorio (no persistido) para generar la carta de contratación
     * sin abrir periodo laboral cuando las colas se abren solo al pasar a ficha.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function transientActivePeriodFromProfileAttributes(
        PersonalRequisitionFichaEntry $entry,
        array $attributes,
    ): EmployeeFichaEmploymentPeriod {
        $sequence = (int) EmployeeFichaEmploymentPeriod::query()
            ->where('personal_requisition_ficha_entry_id', $entry->id)
            ->max('sequence') + 1;

        return new EmployeeFichaEmploymentPeriod([
            'personal_requisition_ficha_entry_id' => $entry->id,
            'personal_requisition_id' => $entry->personal_requisition_id,
            'sequence' => max(1, $sequence),
            'status' => EmployeeFichaEmploymentPeriod::STATUS_ACTIVO,
            ...$this->periodAttributesFromProfileData($attributes),
        ]);
    }

    public function syncProfileFromActivePeriod(PersonalRequisitionFichaEntry $entry, ?EmployeeFichaProfile $profile = null): EmployeeFichaProfile
    {
        $profile ??= $entry->profile ?? new EmployeeFichaProfile([
            'personal_requisition_ficha_entry_id' => $entry->id,
        ]);

        $period = $this->activePeriod($entry);

        if ($period !== null) {
            $profile->fill($period->profileSnapshotAttributes());

            return $profile;
        }

        $latestClosed = $this->latestClosedPeriod($entry);

        if ($latestClosed !== null) {
            $profile->fill($latestClosed->profileSnapshotAttributes());

            return $profile;
        }

        $profile->employment_status = EmployeeFichaProfile::STATUS_ACTIVO;
        $profile->termination_date = null;

        return $profile;
    }

    public function syncProfileAfterTermination(PersonalRequisitionFichaEntry $entry): EmployeeFichaProfile
    {
        $profile = $entry->profile ?? new EmployeeFichaProfile([
            'personal_requisition_ficha_entry_id' => $entry->id,
            'document_number' => $entry->hired_document,
            'full_name' => $entry->hired_full_name,
        ]);

        $latestClosed = $this->latestClosedPeriod($entry);

        if ($latestClosed !== null) {
            $profile->fill($latestClosed->profileSnapshotAttributes());
        } else {
            $profile->employment_status = EmployeeFichaProfile::STATUS_DESVINCULADO;
        }

        $profile->save();

        return $profile->fresh();
    }

    /**
     * Reabre un periodo cerrado (revierte desvinculacion). No toca archivos; el caller borra cartas.
     */
    public function reopenClosedPeriod(EmployeeFichaEmploymentPeriod $period): EmployeeFichaEmploymentPeriod
    {
        if ($period->status !== EmployeeFichaEmploymentPeriod::STATUS_CERRADO) {
            throw ValidationException::withMessages([
                'employment_period' => 'Solo se puede revertir un vinculo cerrado.',
            ]);
        }

        $entry = $period->fichaEntry;

        if ($entry === null) {
            throw ValidationException::withMessages([
                'employment_period' => 'No se encontro la ficha del empleado.',
            ]);
        }

        if ($this->activePeriod($entry) !== null) {
            throw ValidationException::withMessages([
                'employment_period' => 'El empleado ya tiene un vinculo laboral activo.',
            ]);
        }

        $period->fill([
            'status' => EmployeeFichaEmploymentPeriod::STATUS_ACTIVO,
            'termination_cause_code' => null,
            'termination_cause_name' => null,
            'is_rehireable' => null,
            'last_work_day' => null,
            'termination_date' => null,
            'termination_notes' => null,
            'termination_letter_type' => null,
            'termination_letter_path' => null,
            'closed_by' => null,
        ]);
        $period->save();

        $entry->loadMissing('profile');
        $profile = $this->syncProfileFromActivePeriod($entry);
        $profile->save();

        return $period->fresh();
    }

    public function activePeriod(PersonalRequisitionFichaEntry $entry): ?EmployeeFichaEmploymentPeriod
    {
        return EmployeeFichaEmploymentPeriod::query()
            ->where('personal_requisition_ficha_entry_id', $entry->id)
            ->active()
            ->first();
    }

    /**
     * Invariante de negocio: perfil `activo` en ficha (ya movido) debe tener periodo abierto.
     * Crea el periodo faltante (legado / import / fecha retiro vaciada sin reabrir vinculo).
     */
    public function ensureOpenPeriodIfProfileActive(
        PersonalRequisitionFichaEntry $entry,
        int $userId,
    ): ?EmployeeFichaEmploymentPeriod {
        $entry->loadMissing('profile');
        $profile = $entry->profile;

        $existing = $this->activePeriod($entry);

        if ($profile === null || $profile->employment_status !== EmployeeFichaProfile::STATUS_ACTIVO) {
            return $existing;
        }

        if ($existing !== null) {
            return $existing;
        }

        if ($entry->moved_to_ficha_at === null) {
            return null;
        }

        $openedBy = $userId > 0
            ? $userId
            : (int) ($entry->moved_to_ficha_by ?? $entry->created_by ?? 0);

        if ($openedBy <= 0) {
            $openedBy = 1;
        }

        try {
            return $this->openPeriod(
                $entry,
                $profile->getAttributes(),
                $openedBy,
                $entry->personal_requisition_id,
            );
        } catch (ValidationException) {
            // Historial inconsistente (perfil activo con vínculo desvinculado): no romper la ficha.
            return null;
        }
    }

    /**
     * Invariante: perfil `desvinculado` debe tener al menos un periodo cerrado
     * para poder generar cartas (legado/import sin pasar por modal desvinculación).
     */
    public function ensureClosedPeriodIfProfileDesvinculado(
        PersonalRequisitionFichaEntry $entry,
        int $userId,
    ): ?EmployeeFichaEmploymentPeriod {
        $entry->loadMissing('profile');
        $profile = $entry->profile;

        $existingClosed = $this->latestClosedPeriod($entry);

        if ($profile === null || $profile->employment_status !== EmployeeFichaProfile::STATUS_DESVINCULADO) {
            return $existingClosed;
        }

        if ($existingClosed !== null) {
            return $existingClosed;
        }

        $closedBy = $userId > 0
            ? $userId
            : (int) ($entry->moved_to_ficha_by ?? $entry->created_by ?? 0);

        if ($closedBy <= 0) {
            $closedBy = 1;
        }

        // Perfil desvinculado con vínculo aún activo: cerrarlo para alinear historial y cartas.
        if ($this->activePeriod($entry) !== null) {
            $terminationDate = $profile->termination_date?->toDateString()
                ?? now()->toDateString();

            return $this->closeActivePeriod($entry, [
                'termination_cause_code' => '',
                'termination_date' => $terminationDate,
                'last_work_day' => $terminationDate,
                'is_rehireable' => null,
            ], $closedBy);
        }

        if ($entry->moved_to_ficha_at === null && $profile->hire_date === null) {
            return null;
        }

        $terminationDate = $profile->termination_date?->toDateString();
        $profileAttributes = $profile->getAttributes();

        // Mismo contrato (misma requisición o misma fecha de ingreso): se alinea el cierre
        // en el periodo existente en lugar de crear un vínculo duplicado.
        $twin = $this->findPeriodMatchingLinkage(
            $entry,
            $entry->personal_requisition_id,
            $profileAttributes['hire_date'] ?? null,
        );

        if ($twin !== null) {
            $twin->fill([
                'status' => EmployeeFichaEmploymentPeriod::STATUS_CERRADO,
                'closed_by' => $closedBy,
                'termination_date' => $terminationDate ?? $twin->termination_date,
                'last_work_day' => $terminationDate ?? $twin->last_work_day,
                ...$this->periodAttributesFromProfileData($profileAttributes),
            ]);
            $twin->save();
            $this->syncCatalogNamesOnPeriod($twin);

            return $twin->fresh() ?? $twin;
        }

        $sequence = (int) EmployeeFichaEmploymentPeriod::query()
            ->where('personal_requisition_ficha_entry_id', $entry->id)
            ->max('sequence') + 1;

        $period = EmployeeFichaEmploymentPeriod::query()->create([
            'personal_requisition_ficha_entry_id' => $entry->id,
            'personal_requisition_id' => $entry->personal_requisition_id,
            'sequence' => max(1, $sequence),
            'status' => EmployeeFichaEmploymentPeriod::STATUS_CERRADO,
            'opened_by' => $closedBy,
            'closed_by' => $closedBy,
            'termination_date' => $terminationDate,
            'last_work_day' => $terminationDate,
            'is_rehireable' => null,
            ...$this->periodAttributesFromProfileData($profileAttributes),
        ]);

        $this->syncCatalogNamesOnPeriod($period);

        return $period->fresh();
    }

    /**
     * Abre periodo activo para perfiles `activo` sin vinculo abierto.
     *
     * @return array{scanned: int, opened: int, skipped: int, failed: int}
     */
    public function backfillMissingActivePeriods(?int $limit = null, int $userId = 0): array
    {
        $query = EmployeeFichaProfile::query()
            ->where('employment_status', EmployeeFichaProfile::STATUS_ACTIVO)
            ->whereHas('fichaEntry', static function ($inner): void {
                $inner->whereNotNull('moved_to_ficha_at');
            })
            ->whereDoesntHave('fichaEntry.employmentPeriods', static function ($inner): void {
                $inner->where('status', EmployeeFichaEmploymentPeriod::STATUS_ACTIVO);
            })
            ->with('fichaEntry')
            ->orderBy('id');

        if ($limit !== null) {
            $query->limit(max(1, $limit));
        }

        $scanned = 0;
        $opened = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($query->cursor() as $profile) {
            $scanned++;
            $entry = $profile->fichaEntry;

            if ($entry === null) {
                $skipped++;

                continue;
            }

            try {
                $period = $this->ensureOpenPeriodIfProfileActive($entry, $userId);

                if ($period !== null && $period->status === EmployeeFichaEmploymentPeriod::STATUS_ACTIVO) {
                    $opened++;
                } else {
                    $skipped++;
                }
            } catch (\Throwable) {
                $failed++;
            }
        }

        return [
            'scanned' => $scanned,
            'opened' => $opened,
            'skipped' => $skipped,
            'failed' => $failed,
        ];
    }

    public function latestClosedPeriod(PersonalRequisitionFichaEntry $entry): ?EmployeeFichaEmploymentPeriod
    {
        return EmployeeFichaEmploymentPeriod::query()
            ->where('personal_requisition_ficha_entry_id', $entry->id)
            ->closed()
            ->orderByDesc('sequence')
            ->first();
    }

    public function isRehireable(PersonalRequisitionFichaEntry $entry): bool
    {
        if ($this->activePeriod($entry) !== null) {
            return false;
        }

        $latestClosed = $this->latestClosedPeriod($entry);

        return $latestClosed !== null && $latestClosed->is_rehireable === true;
    }

    /**
     * No recontratable formal: el último periodo cerrado tiene is_rehireable = false.
     * Null o ausencia de periodo no cuentan como No.
     */
    public function isExplicitlyNotRehireable(PersonalRequisitionFichaEntry $entry): bool
    {
        $latestClosed = $this->latestClosedPeriod($entry);

        return $latestClosed !== null && $latestClosed->is_rehireable === false;
    }

    public function hasTerminationFollowup(PersonalRequisitionFichaEntry $entry): bool
    {
        if ($entry->relationLoaded('terminationFollowups')) {
            return $entry->terminationFollowups->isNotEmpty();
        }

        return $entry->terminationFollowups()->exists();
    }

    /**
     * Desvinculado sin fila en Seguimientos y sin No explícito: pide confirmación al marcar Contratado.
     */
    public function isUntrackedDesvinculado(PersonalRequisitionFichaEntry $entry): bool
    {
        $entry->loadMissing('profile');

        return $entry->profile?->employment_status === EmployeeFichaProfile::STATUS_DESVINCULADO
            && ! $this->hasTerminationFollowup($entry)
            && ! $this->isExplicitlyNotRehireable($entry);
    }

    public function isEligibleForRehire(PersonalRequisitionFichaEntry $entry): bool
    {
        return $entry->moved_to_ficha_at !== null
            && $entry->profile?->employment_status === EmployeeFichaProfile::STATUS_DESVINCULADO
            && $this->isRehireable($entry);
    }

    /**
     * @return Collection<int, EmployeeFichaEmploymentPeriod>
     */
    public function historyForEntry(PersonalRequisitionFichaEntry $entry)
    {
        return EmployeeFichaEmploymentPeriod::query()
            ->where('personal_requisition_ficha_entry_id', $entry->id)
            ->with(['requisition:id,code', 'openedBy:id,name', 'closedBy:id,name'])
            ->orderByDesc('sequence')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function periodAttributesFromProfile(EmployeeFichaProfile $profile): array
    {
        return $this->periodAttributesFromProfileData($profile->getAttributes());
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function periodAttributesFromProfileData(array $attributes): array
    {
        return [
            'hire_date' => $attributes['hire_date'] ?? null,
            'salary' => $attributes['salary'] ?? null,
            'position_code' => $attributes['position_code'] ?? null,
            'position_name' => $attributes['position_name'] ?? null,
            'cost_center_code' => $attributes['cost_center_code'] ?? null,
            'cost_center_name' => $attributes['cost_center_name'] ?? null,
            'contract_type_code' => $attributes['contract_type_code'] ?? null,
            'contract_type_name' => $attributes['contract_type_name'] ?? null,
            'contract_end_date' => $attributes['contract_end_date'] ?? null,
            'work_center_name' => $attributes['work_center_name'] ?? null,
            'eps_code' => $attributes['eps_code'] ?? null,
            'eps_name' => $attributes['eps_name'] ?? null,
            'afp_code' => $attributes['afp_code'] ?? null,
            'afp_name' => $attributes['afp_name'] ?? null,
            'linkage_type' => $attributes['linkage_type'] ?? null,
        ];
    }

    private function syncCatalogNamesOnPeriod(EmployeeFichaEmploymentPeriod $period): void
    {
        $map = [
            'eps_code' => ['eps', 'eps_name'],
            'afp_code' => ['afp', 'afp_name'],
            'position_code' => ['position', 'position_name'],
            'cost_center_code' => ['cost_center', 'cost_center_name'],
            'contract_type_code' => ['contract_type', 'contract_type_name'],
        ];

        $dirty = false;

        foreach ($map as $codeField => [$catalogType, $nameField]) {
            $code = $period->{$codeField};

            if ($code === null || $code === '') {
                continue;
            }

            $name = PayrollCatalogItem::query()
                ->ofType($catalogType)
                ->where('code', $code)
                ->value('name');

            if ($name !== null && $period->{$nameField} !== $name) {
                $period->{$nameField} = $name;
                $dirty = true;
            }
        }

        if ($dirty) {
            $period->save();
        }
    }
}
