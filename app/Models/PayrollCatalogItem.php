<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollCatalogItem extends Model
{
    /**
     * Tipo de catálogo al que aplica la clasificación por Grupo.
     */
    public const TYPE_WORK_CENTER = 'work_center';

    protected $fillable = [
        'catalog_type',
        'code',
        'name',
        'commercial_client_group_id',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'commercial_client_group_id' => 'integer',
        ];
    }

    /**
     * Grupo del centro de trabajo (solo aplica al tipo `work_center`).
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CommercialClientGroup::class, 'commercial_client_group_id');
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('catalog_type', $type);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function upsertPair(string $type, ?string $code, ?string $name): ?self
    {
        $code = trim((string) $code);
        $name = trim((string) $name);

        if ($code === '' && $name === '') {
            return null;
        }

        if ($code === '') {
            $code = mb_substr(preg_replace('/\s+/', '_', mb_strtoupper($name)) ?? $name, 0, 50);
        }

        return self::query()->updateOrCreate(
            ['catalog_type' => $type, 'code' => $code],
            ['name' => $name !== '' ? $name : $code, 'is_active' => true]
        );
    }

    /**
     * Alta sin actualización: si el código ya existe devuelve el ítem registrado
     * sin tocar nombre, orden ni estado; si no existe, lo crea.
     */
    public static function createIfMissing(string $type, ?string $code, ?string $name): ?self
    {
        $code = trim((string) $code);
        $name = trim((string) $name);

        if ($code === '' && $name === '') {
            return null;
        }

        if ($code === '') {
            $code = mb_substr(preg_replace('/\s+/', '_', mb_strtoupper($name)) ?? $name, 0, 50);
        }

        return self::query()->firstOrCreate(
            ['catalog_type' => $type, 'code' => $code],
            ['name' => $name !== '' ? $name : $code, 'is_active' => true]
        );
    }
}
