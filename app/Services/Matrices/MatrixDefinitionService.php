<?php

namespace App\Services\Matrices;

use App\Models\Matrices\Matrix;
use App\Models\Matrices\MatrixField;
use App\Models\Matrices\MatrixVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Alta, edición y publicación de la definición de una matriz.
 *
 * Publicar congela la versión: los registros siempre apuntan a la versión
 * con la que se capturaron, aunque la matriz se edite después.
 */
final class MatrixDefinitionService
{
    /** Tope de campos con «mostrar en el listado». */
    public const MAX_TABLE_FIELDS = 20;

    /**
     * Tipos disponibles en V1.1 (incluye tabla repetible).
     *
     * @var list<string>
     */
    public const V1_TYPES = [
        MatrixField::TYPE_TEXT,
        MatrixField::TYPE_TEXTAREA,
        MatrixField::TYPE_NUMBER,
        MatrixField::TYPE_CURRENCY,
        MatrixField::TYPE_DATE,
        MatrixField::TYPE_SELECT,
        MatrixField::TYPE_RADIO,
        MatrixField::TYPE_CHECKBOX,
        MatrixField::TYPE_FILE,
        MatrixField::TYPE_SIGNATURE,
        MatrixField::TYPE_TABLE,
    ];

    /** Operadores admitidos en una condición de visibilidad. */
    public const SHOW_WHEN_OPERATORS = ['equals', 'not_equals', 'empty', 'not_empty'];

    /** Valores iniciales dinámicos admitidos. */
    public const DEFAULT_TOKENS = ['today', 'current_user_name'];

    /**
     * @param  array{name: string, description?: ?string, area_key: string, fields: array<int, array<string, mixed>>}  $data
     */
    public function create(User $user, array $data): Matrix
    {
        return DB::transaction(function () use ($user, $data): Matrix {
            $matrix = Matrix::create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'area_key' => $data['area_key'],
                'owner_user_id' => $user->id,
                'updated_by_user_id' => $user->id,
                'status' => Matrix::STATUS_DRAFT,
            ]);

            $matrix->forceFill(['code' => sprintf('MX-%05d', $matrix->id)])->save();

            $version = $this->createVersion($matrix);
            $this->replaceFields($version, $data['fields']);

            return $matrix->refresh();
        });
    }

    /**
     * Guarda los cambios sobre un borrador. Si la matriz ya estaba publicada,
     * crea una versión nueva en estado borrador sin tocar la versión vigente.
     *
     * @param  array{name: string, description?: ?string, area_key: string, fields: array<int, array<string, mixed>>}  $data
     */
    public function update(Matrix $matrix, array $data, User $user): Matrix
    {
        return DB::transaction(function () use ($matrix, $data, $user): Matrix {
            $matrix->fill([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'area_key' => $data['area_key'],
                'updated_by_user_id' => $user->id,
            ])->save();

            $version = $this->draftVersionFor($matrix);
            $this->replaceFields($version, $data['fields']);

            return $matrix->refresh();
        });
    }

    public function publish(Matrix $matrix, User $user): MatrixVersion
    {
        return DB::transaction(function () use ($matrix, $user): MatrixVersion {
            $version = $this->latestDraftVersion($matrix);

            if ($version === null) {
                throw ValidationException::withMessages([
                    'matrix' => 'No hay cambios pendientes por publicar.',
                ]);
            }

            if ($version->fields()->count() === 0) {
                throw ValidationException::withMessages([
                    'fields' => 'Agrega al menos un campo antes de publicar la matriz.',
                ]);
            }

            $version->forceFill([
                'status' => MatrixVersion::STATUS_PUBLISHED,
                'published_at' => now(),
                'published_by_user_id' => $user->id,
            ])->save();

            $matrix->forceFill([
                'status' => Matrix::STATUS_PUBLISHED,
                'current_version_id' => $version->id,
                'updated_by_user_id' => $user->id,
                'archived_at' => null,
            ])->save();

            return $version;
        });
    }

    public function archive(Matrix $matrix): void
    {
        DB::transaction(function () use ($matrix): void {
            $matrix->forceFill([
                'status' => Matrix::STATUS_ARCHIVED,
                'archived_at' => now(),
            ])->save();
        });
    }

    public function latestDraftVersion(Matrix $matrix): ?MatrixVersion
    {
        $current = $matrix->currentVersion;

        if ($current instanceof MatrixVersion && $current->isDraft()) {
            return $current;
        }

        return MatrixVersion::query()
            ->where('matrix_id', $matrix->id)
            ->where('status', MatrixVersion::STATUS_DRAFT)
            ->orderByDesc('version_number')
            ->first();
    }

    private function draftVersionFor(Matrix $matrix): MatrixVersion
    {
        return $this->latestDraftVersion($matrix) ?? $this->createVersion($matrix);
    }

    private function createVersion(Matrix $matrix): MatrixVersion
    {
        $next = (int) MatrixVersion::query()
            ->where('matrix_id', $matrix->id)
            ->max('version_number') + 1;

        return MatrixVersion::create([
            'matrix_id' => $matrix->id,
            'version_number' => $next,
            'status' => MatrixVersion::STATUS_DRAFT,
        ]);
    }

    /**
     * Reemplaza los campos de una versión en borrador.
     *
     * @param  array<int, array<string, mixed>>  $fields
     */
    private function replaceFields(MatrixVersion $version, array $fields): void
    {
        $fields = $this->normalizeFields($fields);

        if ($fields === []) {
            throw ValidationException::withMessages([
                'fields' => 'Agrega al menos un campo a la matriz.',
            ]);
        }

        MatrixField::query()
            ->where('matrix_version_id', $version->id)
            ->delete();

        foreach ($fields as $index => $field) {
            MatrixField::create([
                'matrix_version_id' => $version->id,
                'field_key' => $field['field_key'],
                'label' => $field['label'],
                'type' => $field['type'],
                'section' => $field['section'],
                'help' => $field['help'],
                'placeholder' => $field['placeholder'],
                'required' => $field['required'],
                'options' => $field['options'],
                'rules' => $field['rules'],
                'default_value' => $field['default_value'],
                'sort' => $index + 1,
                'col_span' => $field['col_span'],
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<int, array<string, mixed>>
     */
    public function normalizeFields(array $fields): array
    {
        $normalized = [];
        $usedKeys = [];
        $usedLabels = [];
        $tableColumns = 0;
        $lookupKeys = 0;

        foreach ($fields as $field) {
            $type = (string) ($field['type'] ?? '');

            if (! in_array($type, self::V1_TYPES, true)) {
                continue;
            }

            $label = trim((string) ($field['label'] ?? ''));

            if ($label === '') {
                throw ValidationException::withMessages([
                    'fields' => 'Todos los campos deben tener un nombre.',
                ]);
            }

            // Dos campos no pueden llamarse igual: el listado y el export los confunden.
            $labelIdentity = Str::lower(preg_replace('/\s+/u', ' ', $label) ?? $label);

            if (in_array($labelIdentity, $usedLabels, true)) {
                throw ValidationException::withMessages([
                    'fields' => "El nombre de campo «{$label}» está repetido. Usa un nombre distinto.",
                ]);
            }

            $usedLabels[] = $labelIdentity;

            $fieldKey = trim((string) ($field['field_key'] ?? ''));

            if ($fieldKey === '' || in_array($fieldKey, $usedKeys, true)) {
                do {
                    $fieldKey = 'f_'.Str::lower(Str::random(8));
                } while (in_array($fieldKey, $usedKeys, true));
            }

            $usedKeys[] = $fieldKey;

            $options = $this->normalizeOptions($field['options'] ?? [], $type);

            $showInTable = $type !== MatrixField::TYPE_TABLE
                && $type !== MatrixField::TYPE_FILE
                && $type !== MatrixField::TYPE_SIGNATURE
                && (bool) ($field['show_in_table'] ?? false);

            if ($showInTable) {
                $tableColumns++;

                if ($tableColumns > self::MAX_TABLE_FIELDS) {
                    throw ValidationException::withMessages([
                        'fields' => 'Puedes mostrar máximo '.self::MAX_TABLE_FIELDS.' campos como columnas del listado.',
                    ]);
                }
            }

            $lookupRole = (string) ($field['lookup_role'] ?? '');

            if ($lookupRole === 'key') {
                $lookupKeys++;
            }

            $normalized[] = [
                'field_key' => $fieldKey,
                'label' => $label,
                'type' => $type,
                'section' => $this->nullableString($field['section'] ?? null, 120),
                'help' => $this->nullableString($field['help'] ?? null, 255),
                'placeholder' => $this->nullableString($field['placeholder'] ?? null, 160),
                'required' => (bool) ($field['required'] ?? false),
                'options' => $options,
                'rules' => $this->normalizeRules($field, $type, $label),
                'default_value' => $this->normalizeDefault($field, $type),
                'col_span' => in_array((int) ($field['col_span'] ?? 12), [4, 6, 12], true)
                    ? (int) ($field['col_span'] ?? 12)
                    : 12,
            ];
        }

        if ($lookupKeys > 1) {
            throw ValidationException::withMessages([
                'fields' => 'Solo un campo puede ser la llave de consulta a la Ficha (por ejemplo la cédula).',
            ]);
        }

        $this->assertNoConditionCycles($normalized);

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private function normalizeRules(array $field, string $type, string $label): array
    {
        $rules = [
            'show_in_table' => $type !== MatrixField::TYPE_TABLE
                && $type !== MatrixField::TYPE_FILE
                && $type !== MatrixField::TYPE_SIGNATURE
                && (bool) ($field['show_in_table'] ?? false),
            'filterable' => (bool) ($field['filterable'] ?? false),
            'preserve_case' => (bool) ($field['preserve_case'] ?? false),
        ];

        if (in_array($type, [MatrixField::TYPE_NUMBER, MatrixField::TYPE_CURRENCY, MatrixField::TYPE_TEXT, MatrixField::TYPE_TEXTAREA], true)) {
            $min = $field['min'] ?? null;
            $max = $field['max'] ?? null;

            if (is_numeric($min)) {
                $rules['min'] = (float) $min;
            }

            if (is_numeric($max)) {
                $rules['max'] = (float) $max;
            }
        }

        if (in_array($type, [MatrixField::TYPE_TEXT, MatrixField::TYPE_TEXTAREA], true)) {
            $maxLength = (int) ($field['max_length'] ?? 0);

            if ($maxLength > 0) {
                $rules['max_length'] = $maxLength;
            }
        }

        if ($type === MatrixField::TYPE_FILE) {
            $extensions = $this->normalizeExtensions($field['allowed_extensions'] ?? []);

            if ($extensions !== []) {
                $rules['allowed_extensions'] = $extensions;
            }
        }

        if (in_array($type, [MatrixField::TYPE_TEXT, MatrixField::TYPE_NUMBER, MatrixField::TYPE_DATE], true)) {
            $rules['unique_in_matrix'] = (bool) ($field['unique_in_matrix'] ?? false);
        }

        $condition = $this->normalizeShowWhen($field['show_when'] ?? null);

        if ($condition !== null) {
            $rules['show_when'] = $condition;
        }

        $lookup = $this->normalizeLookup($field);

        if ($lookup !== null) {
            $rules = [...$rules, ...$lookup];
        }

        if ($type === MatrixField::TYPE_TABLE) {
            $columns = $this->normalizeTableColumns($field['table_columns'] ?? [], $label);

            if ($columns === []) {
                throw ValidationException::withMessages([
                    'fields' => "El campo tabla «{$label}» necesita al menos una columna.",
                ]);
            }

            $rules['table_columns'] = $columns;
            $rules['min_rows'] = max(0, (int) ($field['min_rows'] ?? 0));
            $rules['max_rows'] = max(1, min(
                (int) config('matrices.table.max_rows', 100),
                (int) ($field['max_rows'] ?? 20),
            ));
            $rules['filterable'] = false;
        }

        return $rules;
    }

    /**
     * @return array{field_key: string, operator: string, value: string}|null
     */
    private function normalizeShowWhen(mixed $condition): ?array
    {
        if (! is_array($condition)) {
            return null;
        }

        $fieldKey = trim((string) ($condition['field_key'] ?? ''));

        if ($fieldKey === '') {
            return null;
        }

        $operator = (string) ($condition['operator'] ?? 'equals');

        if (! in_array($operator, self::SHOW_WHEN_OPERATORS, true)) {
            $operator = 'equals';
        }

        return [
            'field_key' => $fieldKey,
            'operator' => $operator,
            'value' => trim((string) ($condition['value'] ?? '')),
        ];
    }

    /**
     * @return array<string, string>|null
     */
    private function normalizeLookup(array $field): ?array
    {
        $role = (string) ($field['lookup_role'] ?? '');

        if (! in_array($role, ['key', 'fill'], true)) {
            return null;
        }

        $attributes = array_keys((array) config('matrices.ficha_lookup.attributes', []));
        $attribute = (string) ($field['lookup_attribute'] ?? '');

        if (! in_array($attribute, $attributes, true)) {
            if ($role === 'key') {
                $attribute = 'document_number';
            } else {
                throw ValidationException::withMessages([
                    'fields' => 'El campo enlazado a la Ficha debe elegir un dato de la lista permitida.',
                ]);
            }
        }

        return [
            'lookup_role' => $role,
            'lookup_source' => MatrixFichaLookupService::SOURCE,
            'lookup_attribute' => $attribute,
        ];
    }

    /**
     * @return list<string>
     */
    private function normalizeExtensions(mixed $extensions): array
    {
        if (is_string($extensions)) {
            $extensions = preg_split('/[\s,;]+/', $extensions) ?: [];
        }

        if (! is_array($extensions)) {
            return [];
        }

        $clean = [];

        foreach ($extensions as $extension) {
            $extension = Str::lower(trim((string) $extension, " .\t\n\r\0\x0B"));

            if ($extension !== '' && preg_match('/^[a-z0-9]{1,10}$/', $extension) === 1) {
                $clean[] = $extension;
            }
        }

        return array_values(array_unique($clean));
    }

    /**
     * @return list<array{key: string, label: string, type: string, required: bool}>
     */
    private function normalizeTableColumns(mixed $columns, string $fieldLabel): array
    {
        if (! is_array($columns)) {
            return [];
        }

        $normalized = [];
        $usedKeys = [];

        foreach ($columns as $column) {
            if (! is_array($column)) {
                continue;
            }

            $label = trim((string) ($column['label'] ?? ''));

            if ($label === '') {
                continue;
            }

            $key = trim((string) ($column['key'] ?? ''));

            if ($key === '' || in_array($key, $usedKeys, true)) {
                $key = Str::slug($label, '_') ?: 'col_'.(count($usedKeys) + 1);

                $base = $key;
                $suffix = 2;

                while (in_array($key, $usedKeys, true)) {
                    $key = $base.'_'.$suffix;
                    $suffix++;
                }
            }

            $usedKeys[] = $key;

            $normalized[] = [
                'key' => $key,
                'label' => $label,
                'type' => in_array($column['type'] ?? '', ['text', 'number', 'date', 'select'], true)
                    ? (string) $column['type']
                    : 'text',
                'required' => (bool) ($column['required'] ?? false),
            ];
        }

        if (count($normalized) > (int) config('matrices.table.max_columns', 12)) {
            throw ValidationException::withMessages([
                'fields' => "La tabla «{$fieldLabel}» admite máximo ".config('matrices.table.max_columns', 12).' columnas.',
            ]);
        }

        return $normalized;
    }

    /**
     * Valor inicial: literal, `today` o `current_user_name`.
     */
    private function normalizeDefault(array $field, string $type): ?string
    {
        $value = trim((string) ($field['default_value'] ?? ''));

        if ($value === '') {
            return null;
        }

        if (in_array($value, self::DEFAULT_TOKENS, true)) {
            return $value;
        }

        if (! in_array($type, [MatrixField::TYPE_TEXT, MatrixField::TYPE_TEXTAREA, MatrixField::TYPE_NUMBER, MatrixField::TYPE_CURRENCY, MatrixField::TYPE_DATE], true)) {
            return null;
        }

        return Str::limit($value, 160, '');
    }

    /**
     * Rechaza condiciones que apunten a sí mismas o que formen un ciclo.
     *
     * @param  array<int, array<string, mixed>>  $fields
     */
    private function assertNoConditionCycles(array $fields): void
    {
        $conditions = [];

        foreach ($fields as $field) {
            $condition = $field['rules']['show_when'] ?? null;

            if (is_array($condition)) {
                $conditions[$field['field_key']] = (string) $condition['field_key'];
            }
        }

        if ($conditions === []) {
            return;
        }

        $knownKeys = array_column($fields, 'field_key');

        foreach ($conditions as $fieldKey => $target) {
            if (! in_array($target, $knownKeys, true)) {
                throw ValidationException::withMessages([
                    'fields' => 'Una condición apunta a un campo que ya no existe.',
                ]);
            }

            // Recorre la cadena de dependencias: si vuelve al origen, hay ciclo.
            $visited = [$fieldKey];
            $cursor = $target;

            while (isset($conditions[$cursor])) {
                if (in_array($cursor, $visited, true)) {
                    throw ValidationException::withMessages([
                        'fields' => 'Dos campos no pueden depender uno del otro para mostrarse.',
                    ]);
                }

                $visited[] = $cursor;
                $cursor = $conditions[$cursor];
            }
        }
    }

    /**
     * @param  array<int, mixed>  $options
     * @return array<int, array{key: string, label: string}>|null
     */
    private function normalizeOptions(array $options, string $type): ?array
    {
        if (! in_array($type, [MatrixField::TYPE_SELECT, MatrixField::TYPE_RADIO, MatrixField::TYPE_CHECKBOX], true)) {
            return null;
        }

        $normalized = [];
        $usedKeys = [];

        foreach ($options as $option) {
            $label = '';

            if (is_string($option)) {
                $label = trim($option);
            } elseif (is_array($option)) {
                $label = trim((string) ($option['label'] ?? ''));
            }

            if ($label === '') {
                continue;
            }

            $key = is_array($option) ? trim((string) ($option['key'] ?? '')) : '';

            if ($key === '' || in_array($key, $usedKeys, true)) {
                $key = Str::slug($label, '_');

                if ($key === '') {
                    $key = 'opt_'.(count($usedKeys) + 1);
                }

                $base = $key;
                $suffix = 2;

                while (in_array($key, $usedKeys, true)) {
                    $key = $base.'_'.$suffix;
                    $suffix++;
                }
            }

            $usedKeys[] = $key;
            $normalized[] = ['key' => $key, 'label' => $label];
        }

        if ($normalized === []) {
            throw ValidationException::withMessages([
                'fields' => 'Los campos de selección necesitan al menos una opción.',
            ]);
        }

        return $normalized;
    }

    private function nullableString(mixed $value, int $max): ?string
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '') {
            return null;
        }

        return Str::limit($value, $max, '');
    }
}
