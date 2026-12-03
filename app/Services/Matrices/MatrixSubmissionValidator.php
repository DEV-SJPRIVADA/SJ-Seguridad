<?php

namespace App\Services\Matrices;

use App\Models\Matrices\MatrixField;
use App\Models\Matrices\MatrixSubmissionValue;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Validación de los valores de un registro contra los campos de su versión.
 */
final class MatrixSubmissionValidator
{
    public const MAX_FILE_BYTES = 10 * 1024 * 1024;

    public const MAX_FILES_PER_RECORD = 10;

    /** Extensiones que el formulario acepta por defecto (compatibilidad). */
    public const DEFAULT_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'zip', 'rar'];

    /**
     * @param  Collection<int, MatrixField>  $fields
     * @param  array<string, mixed>  $payload
     * @param  array<string, int>  $existingFileCounts
     * @param  array<string, bool>  $existingSignatures
     */
    public function validate(
        Collection $fields,
        array $payload,
        array $existingFileCounts = [],
        array $existingSignatures = [],
        ?int $ignoreSubmissionId = null,
    ): void {
        $errors = [];

        // Visibilidad condicional: un campo oculto no exige ni valida valor.
        $visibility = MatrixConditionEvaluator::visibilityMap($fields, (array) ($payload['values'] ?? []));

        foreach ($fields as $field) {
            if (! ($visibility[$field->field_key] ?? true)) {
                continue;
            }

            $key = $field->field_key;
            $value = $payload['values'][$key] ?? null;

            if ($field->required && ! $field->isFileType() && $this->isEmpty($value, $field)) {
                $errors["values.{$key}"] = "El campo {$field->label} es obligatorio.";

                continue;
            }

            if ($value === null || $value === '') {
                continue;
            }

            $this->validateValue($field, $value, $errors, $ignoreSubmissionId);
        }

        $errors = array_merge($errors, $this->validateAttachments($fields, $payload, $existingFileCounts, $existingSignatures, $visibility));

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Valores que quedaron ocultos: no se persisten.
     *
     * @param  Collection<int, MatrixField>  $fields
     * @param  array<string, mixed>  $values
     * @return list<string>
     */
    public function hiddenKeys(Collection $fields, array $values): array
    {
        $visibility = MatrixConditionEvaluator::visibilityMap($fields, $values);

        $hidden = [];

        foreach ($visibility as $key => $visible) {
            if (! $visible) {
                $hidden[] = $key;
            }
        }

        return $hidden;
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function validateValue(MatrixField $field, mixed $value, array &$errors, ?int $ignoreSubmissionId = null): void
    {
        $key = $field->field_key;
        $rules = $field->ruleSet();

        switch ($field->type) {
            case MatrixField::TYPE_TEXT:
                $limit = (int) ($rules['max_length'] ?? 500);

                if (! is_scalar($value) || mb_strlen((string) $value) > $limit) {
                    $errors["values.{$key}"] = "El campo {$field->label} admite máximo {$limit} caracteres.";
                }
                break;

            case MatrixField::TYPE_TEXTAREA:
                $limit = (int) ($rules['max_length'] ?? 5000);

                if (! is_scalar($value) || mb_strlen((string) $value) > $limit) {
                    $errors["values.{$key}"] = "El campo {$field->label} admite máximo {$limit} caracteres.";
                }
                break;

            case MatrixField::TYPE_NUMBER:
            case MatrixField::TYPE_CURRENCY:
                if (! is_numeric($value)) {
                    $errors["values.{$key}"] = "El campo {$field->label} debe ser numérico.";

                    break;
                }

                if (! is_finite((float) $value)) {
                    $errors["values.{$key}"] = "El campo {$field->label} no es un número válido.";

                    break;
                }

                $number = (float) $value;

                if (isset($rules['min']) && $number < (float) $rules['min']) {
                    $errors["values.{$key}"] = "El campo {$field->label} debe ser mayor o igual a {$rules['min']}.";
                }

                if (isset($rules['max']) && $number > (float) $rules['max']) {
                    $errors["values.{$key}"] = "El campo {$field->label} debe ser menor o igual a {$rules['max']}.";
                }
                break;

            case MatrixField::TYPE_DATE:
                if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                    $errors["values.{$key}"] = "El campo {$field->label} debe ser una fecha válida.";
                }
                break;

            case MatrixField::TYPE_SELECT:
            case MatrixField::TYPE_RADIO:
                if (! in_array((string) $value, $field->optionKeys(), true)) {
                    $errors["values.{$key}"] = "El valor seleccionado en {$field->label} no es válido.";
                }
                break;

            case MatrixField::TYPE_CHECKBOX:
                if (! is_array($value)) {
                    $errors["values.{$key}"] = "El campo {$field->label} debe ser una lista de opciones.";
                    break;
                }

                foreach ($value as $option) {
                    if (! in_array((string) $option, $field->optionKeys(), true)) {
                        $errors["values.{$key}"] = "Una de las opciones de {$field->label} no es válida.";
                        break;
                    }
                }
                break;

            case MatrixField::TYPE_TABLE:
                $this->validateTable($field, $value, $errors);
                break;
        }

        // Unicidad dentro de la matriz: aplica a texto, número y fecha.
        if ($field->isUniqueInMatrix() && in_array($field->type, [
            MatrixField::TYPE_TEXT,
            MatrixField::TYPE_NUMBER,
            MatrixField::TYPE_DATE,
        ], true) && ! isset($errors["values.{$key}"]) && is_scalar($value)) {
            $this->assertUnique($field, (string) $value, $errors, $ignoreSubmissionId);
        }
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function validateTable(MatrixField $field, mixed $value, array &$errors): void
    {
        $key = $field->field_key;
        $rules = $field->ruleSet();
        $columns = $field->tableColumns();

        if ($columns === []) {
            $errors["values.{$key}"] = "El campo {$field->label} no tiene columnas configuradas.";

            return;
        }

        if (! is_array($value)) {
            $errors["values.{$key}"] = "El campo {$field->label} debe ser una lista de filas.";

            return;
        }

        $rows = array_values($value);
        $minRows = (int) ($rules['min_rows'] ?? 0);
        $maxRows = (int) ($rules['max_rows'] ?? 20);

        if (count($rows) < $minRows) {
            $errors["values.{$key}"] = "El campo {$field->label} necesita al menos {$minRows} fila(s).";

            return;
        }

        if (count($rows) > $maxRows) {
            $errors["values.{$key}"] = "El campo {$field->label} admite máximo {$maxRows} fila(s).";

            return;
        }

        $allowedTypes = ['text', 'number', 'date', 'select'];

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                $errors["values.{$key}"] = 'La fila '.($index + 1)." de {$field->label} no es válida.";

                return;
            }

            $visibleRow = false;

            foreach ($columns as $column) {
                if (! in_array($column['type'], $allowedTypes, true)) {
                    continue;
                }

                $cell = trim((string) ($row[$column['key']] ?? ''));

                if ($column['required'] && $cell === '') {
                    $errors["values.{$key}"] = 'La fila '.($index + 1)." de {$field->label}: «{$column['label']}» es obligatorio.";

                    return;
                }

                if ($cell === '') {
                    continue;
                }

                $visibleRow = true;

                if ($column['type'] === 'number' && ! is_numeric($cell)) {
                    $errors["values.{$key}"] = 'La fila '.($index + 1)." de {$field->label}: «{$column['label']}» debe ser numérico.";

                    return;
                }

                if ($column['type'] === 'date' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $cell) !== 1) {
                    $errors["values.{$key}"] = 'La fila '.($index + 1)." de {$field->label}: «{$column['label']}» debe ser una fecha válida.";

                    return;
                }
            }

            // Una fila completamente vacía se descarta al guardar; no se exige nada.
            if (! $visibleRow && $minRows > 0) {
                $errors["values.{$key}"] = 'Completa la fila '.($index + 1)." de {$field->label}.";

                return;
            }
        }
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function assertUnique(MatrixField $field, string $value, array &$errors, ?int $ignoreSubmissionId): void
    {
        $exists = MatrixSubmissionValue::query()
            ->where('field_id', $field->id)
            ->whereRaw('LOWER(value_text) = ?', [mb_strtolower(trim($value), 'UTF-8')])
            ->when($ignoreSubmissionId !== null, fn ($query) => $query->where('submission_id', '!=', $ignoreSubmissionId))
            ->whereHas('submission', fn ($query) => $query->whereNull('archived_at'))
            ->exists();

        if ($exists) {
            $errors["values.{$field->field_key}"] = "Ya existe un registro con ese valor en «{$field->label}».";
        }
    }

    /**
     * @param  Collection<int, MatrixField>  $fields
     * @param  array<string, mixed>  $payload
     * @param  array<string, int>  $existingFileCounts
     * @param  array<string, bool>  $existingSignatures
     * @param  array<string, bool>  $visibility
     * @return array<string, string>
     */
    private function validateAttachments(
        Collection $fields,
        array $payload,
        array $existingFileCounts,
        array $existingSignatures,
        array $visibility,
    ): array {
        $errors = [];

        foreach ($fields as $field) {
            if (! ($visibility[$field->field_key] ?? true)) {
                continue;
            }

            if ($field->type === MatrixField::TYPE_FILE) {
                $files = $payload['files'][$field->field_key] ?? [];
                $files = is_array($files) ? array_filter($files, fn ($file) => $file instanceof UploadedFile) : [];
                $total = count($files) + (int) ($existingFileCounts[$field->field_key] ?? 0);

                if ($total > self::MAX_FILES_PER_RECORD) {
                    $errors["files.{$field->field_key}"] = "El campo {$field->label} admite máximo ".self::MAX_FILES_PER_RECORD.' archivos por registro.';
                }

                if ($field->required && $total === 0) {
                    $errors["files.{$field->field_key}"] = "Adjunta al menos un archivo en {$field->label}.";
                }

                $allowed = $this->allowedExtensions($field);

                foreach ($files as $file) {
                    if ($file->getSize() > self::MAX_FILE_BYTES) {
                        $errors["files.{$field->field_key}"] = "Cada archivo de {$field->label} debe pesar máximo 10 MB.";
                        break;
                    }

                    if ($allowed !== [] && ! in_array(mb_strtolower($file->getClientOriginalExtension()), $allowed, true)) {
                        $errors["files.{$field->field_key}"] = "El archivo de {$field->label} no es de un tipo permitido.";
                        break;
                    }
                }
            }

            if ($field->type === MatrixField::TYPE_SIGNATURE) {
                $hasExisting = (bool) ($existingSignatures[$field->field_key] ?? false);
                $mode = (string) ($payload['signature_mode'][$field->field_key] ?? '');
                $canvas = (string) ($payload['signature_canvas'][$field->field_key] ?? '');

                if (! $hasExisting && $field->required && $mode === '') {
                    $errors["signature_canvas.{$field->field_key}"] = "La firma de {$field->label} es obligatoria.";
                }

                if ($mode === 'draw' && $canvas === '' && ! $hasExisting && $field->required) {
                    $errors["signature_canvas.{$field->field_key}"] = "Dibuja tu firma en {$field->label}.";
                }

                if ($canvas !== '' && ! str_starts_with($canvas, 'data:image/png;base64,')) {
                    $errors["signature_canvas.{$field->field_key}"] = 'La firma dibujada no tiene un formato válido.';
                }
            }
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function allowedExtensions(MatrixField $field): array
    {
        $configured = $field->ruleSet()['allowed_extensions'] ?? null;

        if (! is_array($configured) || $configured === []) {
            return self::DEFAULT_EXTENSIONS;
        }

        return array_values(array_map('strval', $configured));
    }

    private function isEmpty(mixed $value, MatrixField $field): bool
    {
        if ($field->type === MatrixField::TYPE_CHECKBOX) {
            return ! is_array($value) || $value === [];
        }

        if ($field->type === MatrixField::TYPE_TABLE) {
            if (! is_array($value)) {
                return true;
            }

            $rules = $field->ruleSet();
            $minRows = (int) ($rules['min_rows'] ?? 0);

            if ($minRows > 0) {
                return count($value) < $minRows;
            }

            // Sin mínimo: vacío solo si todas las filas están en blanco.
            $meaningful = array_filter(array_map(
                fn ($row): bool => is_array($row) && array_filter($row, fn ($cell): bool => trim((string) $cell) !== '') !== [],
                $value
            ));

            return $meaningful === [];
        }

        return $value === null || $value === '' || (is_string($value) && trim($value) === '');
    }
}
