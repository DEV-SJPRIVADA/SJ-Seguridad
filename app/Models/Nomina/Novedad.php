<?php

namespace App\Models\Nomina;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Novedad extends Model
{
    protected $table = 'nomina_novedades';

    protected $fillable = [
        'empleado_id',
        'fecha',
        'tipo_novedad_id',
        'descuenta_auxilio',
        'afecta_salario',
        'afecta_base_horas',
        'notas',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'descuenta_auxilio' => 'boolean',
            'afecta_salario' => 'boolean',
            'afecta_base_horas' => 'boolean',
        ];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    public function tipoNovedad(): BelongsTo
    {
        return $this->belongsTo(TipoNovedad::class, 'tipo_novedad_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeEntreFechas(Builder $query, string $desde, string $hasta): Builder
    {
        return $query->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta);
    }
}
