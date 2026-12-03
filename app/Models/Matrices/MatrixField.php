<?php

namespace App\Models\Matrices;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatrixField extends Model
{
    public const TYPE_TEXT = 'text';

    public const TYPE_TEXTAREA = 'textarea';

    public const TYPE_NUMBER = 'number';

    public const TYPE_CURRENCY = 'currency';

    public const TYPE_DATE = 'date';

    public const TYPE_SELECT = 'select';

    public const TYPE_RADIO = 'radio';

    public const TYPE_CHECKBOX = 'checkbox';

    public const TYPE_FILE = 'file';

    public const TYPE_SIGNATURE = 'signature';

    public const TYPE_TABLE = 'table';

    /**
     * @var list<string>
     */
    public const TYPES = [
        self::TYPE_TEXT,
        self::TYPE_TEXTAREA,
        self::TYPE_NUMBER,
        self::TYPE_CURRENCY,
        self::TYPE_DATE,
        self::TYPE_SELECT,
        self::TYPE_RADIO,
        self::TYPE_CHECKBOX,
        self::TYPE_FILE,
        self::TYPE_SIGNATURE,
        self::TYPE_TABLE,
    ];

    protected $table = 'matrix_fields';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'matrix_version_id',
        'field_key',
        'label',
        'type',
        'section',
        'help',
        'placeholder',
        'required',
        'options',
        'rules',
        'default_value',
        'sort',
        'col_span',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'required' => 'boolean',
            'options' => 'array',
            'rules' => 'array',
            'sort' => 'integer',
            'col_span' => 'integer',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(MatrixVersion::class, 'matrix_version_id');
    }

    public function isOptionType(): bool
    {
        return in_array($this->type, [self::TYPE_SELECT, self::TYPE_RADIO, self::TYPE_CHECKBOX], true);
    }

    public function isFileType(): bool
    {
        return in_array($this->type, [self::TYPE_FILE, self::TYPE_SIGNATURE], true);
    }

    /**
     * @return list<string>
     */
    public function optionKeys(): array
    {
        $keys = [];

        foreach ($this->options ?? [] as $option) {
            if (! is_array($option)) {
                continue;
            }

            $key = (string) ($option['key'] ?? '');

            if ($key !== '') {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @return array<string, mixed>
     */
    public function ruleSet(): array
    {
        return is_array($this->rules) ? $this->rules : [];
    }

    public function showInTable(): bool
    {
        return (bool) ($this->ruleSet()['show_in_table'] ?? false);
    }

    public function isFilterable(): bool
    {
        return (bool) ($this->ruleSet()['filterable'] ?? false);
    }

    /**
     * Condición de visibilidad: el campo solo aplica cuando otro campo cumple
     * el operador indicado (una sola condición, sin combinaciones).
     *
     * @return array{field_key: string, operator: string, value: string}|null
     */
    public function showWhen(): ?array
    {
        $condition = $this->ruleSet()['show_when'] ?? null;

        if (! is_array($condition) || (string) ($condition['field_key'] ?? '') === '') {
            return null;
        }

        return [
            'field_key' => (string) $condition['field_key'],
            'operator' => (string) ($condition['operator'] ?? 'equals'),
            'value' => (string) ($condition['value'] ?? ''),
        ];
    }

    /**
     * Configuración de consulta a la Ficha (llave o relleno).
     *
     * @return array{role: string, source: string, attribute: string}|null
     */
    public function lookup(): ?array
    {
        $rules = $this->ruleSet();
        $role = (string) ($rules['lookup_role'] ?? '');

        if ($role === '') {
            return null;
        }

        return [
            'role' => $role,
            'source' => (string) ($rules['lookup_source'] ?? 'employee_ficha'),
            'attribute' => (string) ($rules['lookup_attribute'] ?? ''),
        ];
    }

    /**
     * Columnas definidas para un campo tipo tabla.
     *
     * @return list<array{key: string, label: string, type: string, required: bool}>
     */
    public function tableColumns(): array
    {
        $columns = $this->ruleSet()['table_columns'] ?? [];

        if (! is_array($columns)) {
            return [];
        }

        $normalized = [];

        foreach ($columns as $column) {
            if (! is_array($column)) {
                continue;
            }

            $label = trim((string) ($column['label'] ?? ''));
            $key = trim((string) ($column['key'] ?? ''));

            if ($label === '' || $key === '') {
                continue;
            }

            $normalized[] = [
                'key' => $key,
                'label' => $label,
                'type' => in_array($column['type'] ?? '', ['text', 'number', 'date', 'select'], true)
                    ? (string) $column['type']
                    : 'text',
                'required' => (bool) ($column['required'] ?? false),
            ];
        }

        return $normalized;
    }

    public function isUniqueInMatrix(): bool
    {
        return (bool) ($this->ruleSet()['unique_in_matrix'] ?? false);
    }

    public function typeLabel(): string
    {
        return self::labelForType($this->type);
    }

    public static function labelForType(string $type): string
    {
        return match ($type) {
            self::TYPE_TEXT => 'Texto',
            self::TYPE_TEXTAREA => 'Área de texto',
            self::TYPE_NUMBER => 'Número',
            self::TYPE_CURRENCY => 'Moneda',
            self::TYPE_DATE => 'Fecha',
            self::TYPE_SELECT => 'Selección',
            self::TYPE_RADIO => 'Opción única',
            self::TYPE_CHECKBOX => 'Selección múltiple',
            self::TYPE_FILE => 'Adjunto',
            self::TYPE_SIGNATURE => 'Firma',
            self::TYPE_TABLE => 'Tabla (filas repetibles)',
            default => $type,
        };
    }
}
