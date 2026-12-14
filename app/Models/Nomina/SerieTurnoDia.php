<?php

namespace App\Models\Nomina;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Día de una serie de turnos.
 *
 * `descanso` marca el día sin turnos. En los días laborables, `entrada1` y
 * `salida1` son obligatorios y el segundo turno es opcional.
 */
class SerieTurnoDia extends Model
{
    protected $table = 'nomina_series_turnos_dias';

    protected $fillable = [
        'serie_id',
        'orden',
        'descanso',
        'entrada1',
        'salida1',
        'entrada2',
        'salida2',
        'notas',
    ];

    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'descanso' => 'boolean',
        ];
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(SerieTurno::class, 'serie_id');
    }
}
