<?php

namespace App\Models\Nomina;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Empleado incluido en la programación de turnos de un mes.
 *
 * Separado de los turnos: quitar a alguien de la programación del periodo no
 * borra sus turnos, solo deja de mostrarse en la grilla de ese mes.
 */
class TurnoProgramacion extends Model
{
    protected $table = 'nomina_turnos_programacion';

    protected $fillable = [
        'empleado_id',
        'programacion_id',
        'anio',
        'mes',
        'orden',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'programacion_id' => 'integer',
            'anio' => 'integer',
            'mes' => 'integer',
            'orden' => 'integer',
        ];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    public function programacion(): BelongsTo
    {
        return $this->belongsTo(ProgramacionTurno::class, 'programacion_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePeriodo(Builder $query, int $anio, int $mes): Builder
    {
        return $query->where('anio', $anio)->where('mes', $mes);
    }
}
