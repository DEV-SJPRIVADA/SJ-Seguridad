<?php

namespace App\Models\Nomina;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Festivo extends Model
{
    protected $table = 'nomina_festivos';

    protected $fillable = [
        'fecha',
        'anio',
        'nombre',
        'es_generado',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'anio' => 'integer',
            'es_generado' => 'boolean',
        ];
    }

    public function scopeAnio(Builder $query, int $anio): Builder
    {
        return $query->where('anio', $anio);
    }
}
