<?php

namespace App\Models\Nomina;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Serie reutilizable de turnos.
 *
 * Contiene un ciclo ordenado de días (turnos o descanso) que se aplica desde
 * una fecha y se repite hasta el final del mes o del año. No guarda relación
 * con los turnos ya aplicados: editar o eliminar la serie no altera el pasado.
 */
class SerieTurno extends Model
{
    protected $table = 'nomina_series_turnos';

    protected $fillable = [
        'nombre',
        'descripcion',
        'created_by',
        'updated_by',
    ];

    public function dias(): HasMany
    {
        return $this->hasMany(SerieTurnoDia::class, 'serie_id')->orderBy('orden');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
