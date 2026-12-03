<?php

namespace App\Services\Matrices;

use App\Models\Matrices\MatrixField;

/**
 * Evalúa las condiciones de visibilidad (`show_when`) antes de validar y guardar.
 *
 * Una sola condición por campo: se compara contra el valor que viene en el
 * envío del formulario (no contra la base de datos).
 */
final class MatrixConditionEvaluator
{
    /**
     * Mapa field_key => visible.
     *
     * @param  iterable<MatrixField>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, bool>
     */
    public static function visibilityMap(iterable $fields, array $values): array
    {
        $map = [];

        foreach ($fields as $field) {
            $map[$field->field_key] = true;
        }

        // Evaluación en dos pasadas: primero las condiciones simples.
        foreach ($fields as $field) {
            $condition = $field->showWhen();

            if ($condition === null) {
                continue;
            }

            $map[$field->field_key] = self::matches($condition, $values);
        }

        // Si un campo del que depende está oculto, el dependiente también.
        foreach ($fields as $field) {
            $condition = $field->showWhen();

            if ($condition === null) {
                continue;
            }

            if (! ($map[$condition['field_key']] ?? true)) {
                $map[$field->field_key] = false;
            }
        }

        return $map;
    }

    /**
     * @param  array{field_key: string, operator: string, value: string}  $condition
     * @param  array<string, mixed>  $values
     */
    private static function matches(array $condition, array $values): bool
    {
        $raw = $values[$condition['field_key']] ?? null;

        $actual = is_array($raw)
            ? implode(',', array_map('strval', $raw))
            : trim((string) $raw);

        $expected = $condition['value'];

        return match ($condition['operator']) {
            'equals' => $actual === $expected,
            'not_equals' => $actual !== $expected,
            'empty' => $actual === '',
            'not_empty' => $actual !== '',
            default => true,
        };
    }
}
