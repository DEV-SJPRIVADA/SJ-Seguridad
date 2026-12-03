<?php

namespace App\Services\Matrices;

use App\Models\EmployeeFichaProfile;
use App\Models\Matrices\MatrixField;

/**
 * Consulta la Ficha del empleado para autollenar campos de una matriz.
 *
 * Solo devuelve atributos de la lista blanca (`config('matrices.ficha_lookup')`)
 * y únicamente los que la versión de la matriz declaró como enlazados.
 */
final class MatrixFichaLookupService
{
    public const SOURCE = 'employee_ficha';

    /**
     * @return array{found: bool, message: string, attributes: array<string, string>}
     */
    public function lookup(string $documentNumber, array $requestedAttributes): array
    {
        $documentNumber = trim($documentNumber);

        if ($documentNumber === '') {
            return [
                'found' => false,
                'message' => 'Escriba una cédula para consultar la Ficha.',
                'attributes' => [],
            ];
        }

        $allowed = array_keys((array) config('matrices.ficha_lookup.attributes', []));

        $requested = array_values(array_intersect(
            array_map('strval', $requestedAttributes),
            $allowed,
        ));

        if ($requested === []) {
            return ['found' => false, 'message' => 'Esta matriz no consulta datos de la Ficha.', 'attributes' => []];
        }

        $profile = EmployeeFichaProfile::query()
            ->with('fichaEntry.requisition.client')
            ->where('document_number', $documentNumber)
            ->orderByRaw(
                'CASE WHEN employment_status = ? THEN 0 ELSE 1 END',
                [EmployeeFichaProfile::STATUS_ACTIVO]
            )
            ->orderByDesc('id')
            ->first();

        if ($profile === null) {
            return [
                'found' => false,
                'message' => 'No se encontró una ficha con esa cédula. Puede escribir los datos manualmente.',
                'attributes' => [],
            ];
        }

        $attributes = [];

        foreach ($requested as $attribute) {
            $value = $this->valueFor($profile, $attribute);

            if ($value !== null && $value !== '') {
                $attributes[$attribute] = $value;
            }
        }

        return ['found' => true, 'message' => 'Datos encontrados en la Ficha.', 'attributes' => $attributes];
    }

    private function valueFor(EmployeeFichaProfile $profile, string $attribute): ?string
    {
        return match ($attribute) {
            'document_number' => (string) ($profile->document_number ?? ''),
            'full_name' => trim((string) $profile->full_name),
            'position_name' => (string) ($profile->position_name ?? ''),
            'work_center_name' => (string) ($profile->work_center_name ?? ''),
            'client_name' => (string) ($profile->fichaEntry?->clientName() ?? ''),
            'hire_date' => $profile->hire_date?->format('Y-m-d'),
            'email' => (string) ($profile->email ?? ''),
            default => null,
        };
    }

    /**
     * Atributos que pide una colección de campos enlazados a la Ficha.
     *
     * @param  iterable<MatrixField>  $fields
     * @return list<string>
     */
    public function requestedAttributes(iterable $fields): array
    {
        $attributes = [];

        foreach ($fields as $field) {
            $rules = $field->ruleSet();
            $role = (string) ($rules['lookup_role'] ?? '');
            $attribute = (string) ($rules['lookup_attribute'] ?? '');

            if ($role === '' || $attribute === '') {
                continue;
            }

            $attributes[] = $attribute;
        }

        return array_values(array_unique($attributes));
    }

    /**
     * Campo llave (el que dispara la consulta), si la versión lo define.
     *
     * @param  iterable<MatrixField>  $fields
     */
    public function keyField(iterable $fields): ?object
    {
        foreach ($fields as $field) {
            if ((string) ($field->ruleSet()['lookup_role'] ?? '') === 'key') {
                return $field;
            }
        }

        return null;
    }
}
