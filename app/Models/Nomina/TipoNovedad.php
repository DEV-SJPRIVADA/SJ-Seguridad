<?php

namespace App\Models\Nomina;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TipoNovedad extends Model
{
    protected $table = 'nomina_tipos_novedad';

    protected $fillable = [
        'codigo',
        'nombre',
        'descuenta_auxilio',
        'afecta_salario',
        'afecta_base_horas',
        'activo',
        'orden',
    ];

    protected function casts(): array
    {
        return [
            'descuenta_auxilio' => 'boolean',
            'afecta_salario' => 'boolean',
            'afecta_base_horas' => 'boolean',
            'activo' => 'boolean',
            'orden' => 'integer',
        ];
    }

    public function novedades(): HasMany
    {
        return $this->hasMany(Novedad::class, 'tipo_novedad_id');
    }

    public function scopeActivo(Builder $query): Builder
    {
        return $query->where('activo', true);
    }
}
