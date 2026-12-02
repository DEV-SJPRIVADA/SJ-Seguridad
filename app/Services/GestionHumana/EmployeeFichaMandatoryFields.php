<?php

namespace App\Services\GestionHumana;

use App\Models\EmployeeFichaProfile;
use Illuminate\Validation\ValidationException;

/**
 * Campos obligatorios de «Gestionar empleado» (misma lista que el Form Request).
 *
 * Sirve para saber si un pendiente ya puede generar la carta de contratación
 * cuando el parámetro `contract_requires_complete_ficha` está activo.
 */
final class EmployeeFichaMandatoryFields
{
    public const MESSAGE_INCOMPLETE = 'Complete los campos obligatorios de la ficha con «Gestionar empleado» antes de generar la carta de contratación.';

    /**
     * @var list<string>
     */
    public const PROFILE_KEYS = [
        'first_surname',
        'first_name',
        'birth_place',
        'sex',
        'salary',
        'hire_date',
        'cost_center_code',
        'position_code',
        'eps_code',
        'afp_code',
        'bank_code',
        'account_type',
        'account_number',
        'payment_method_code',
    ];

    /**
     * @var list<string>
     */
    public const PAYROLL_EXTRA_KEYS = [
        'ccf_code',
    ];

    /**
     * @var array<string, string>
     */
    public const LABELS = [
        'first_surname' => 'primer apellido',
        'first_name' => 'primer nombre',
        'birth_place' => 'lugar de nacimiento',
        'sex' => 'género',
        'salary' => 'salario',
        'hire_date' => 'fecha de ingreso',
        'cost_center_code' => 'centro de costo',
        'position_code' => 'cargo',
        'eps_code' => 'EPS',
        'afp_code' => 'AFP',
        'bank_code' => 'banco',
        'account_type' => 'tipo de cuenta',
        'account_number' => 'número de cuenta',
        'payment_method_code' => 'forma de pago',
        'ccf_code' => 'caja de compensación',
    ];

    public function isComplete(?EmployeeFichaProfile $profile): bool
    {
        return $this->missingKeys($profile) === [];
    }

    /**
     * @return list<string>
     */
    public function missingLabels(?EmployeeFichaProfile $profile): array
    {
        $labels = [];

        foreach ($this->missingKeys($profile) as $key) {
            $labels[] = self::LABELS[$key] ?? $key;
        }

        return $labels;
    }

    /**
     * @throws ValidationException
     */
    public function assertComplete(?EmployeeFichaProfile $profile): void
    {
        $missing = $this->missingLabels($profile);

        if ($missing === []) {
            return;
        }

        throw ValidationException::withMessages([
            'ficha_entry' => self::MESSAGE_INCOMPLETE.' Faltan: '.implode(', ', $missing).'.',
        ]);
    }

    /**
     * @return list<string>
     */
    private function missingKeys(?EmployeeFichaProfile $profile): array
    {
        if ($profile === null) {
            return array_merge(self::PROFILE_KEYS, self::PAYROLL_EXTRA_KEYS);
        }

        $missing = [];

        foreach (self::PROFILE_KEYS as $key) {
            if (! $this->hasValue($profile->getAttribute($key))) {
                $missing[] = $key;
            }
        }

        foreach (self::PAYROLL_EXTRA_KEYS as $key) {
            if (! $this->hasValue($profile->payrollExtraValue($key))) {
                $missing[] = $key;
            }
        }

        return $missing;
    }

    private function hasValue(mixed $value): bool
    {
        if (is_numeric($value)) {
            return true;
        }

        return filled($value);
    }
}
