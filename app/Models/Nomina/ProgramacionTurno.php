<?php

namespace App\Models\Nomina;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Programación con nombre de turnos de un mes.
 *
 * Agrupa a los empleados programados del periodo (`nomina_turnos_programacion`)
 * y sirve como unidad para filtrar la grilla y liquidar en bloque.
 */
class ProgramacionTurno extends Model
{
    protected $table = 'nomina_programaciones';

    protected $fillable = [
        'area_key',
        'nombre',
        'anio',
        'mes',
        'notas',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'mes' => 'integer',
        ];
    }

    public function empleados(): HasMany
    {
        return $this->hasMany(TurnoProgramacion::class, 'programacion_id')
            ->orderBy('orden')
            ->orderBy('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopePeriodo(Builder $query, int $anio, int $mes): Builder
    {
        return $query->where('anio', $anio)->where('mes', $mes);
    }
}
