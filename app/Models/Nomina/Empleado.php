<?php

namespace App\Models\Nomina;

use App\Models\EmployeeFichaProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Empleado extends Model
{
    protected $table = 'nomina_empleados';

    protected $fillable = [
        'area_key',
        'cedula',
        'nombre',
        'activo',
        'employee_ficha_profile_id',
        'notas',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function fichaProfile(): BelongsTo
    {
        return $this->belongsTo(EmployeeFichaProfile::class, 'employee_ficha_profile_id');
    }

    public function salarios(): HasMany
    {
        return $this->hasMany(EmpleadoSalario::class, 'empleado_id');
    }

    public function turnos(): HasMany
    {
        return $this->hasMany(Turno::class, 'empleado_id');
    }

    public function novedades(): HasMany
    {
        return $this->hasMany(Novedad::class, 'empleado_id');
    }

    public function tvfQuincenas(): HasMany
    {
        return $this->hasMany(TvfQuincena::class, 'empleado_id');
    }

    public function liquidaciones(): HasMany
    {
        return $this->hasMany(Liquidacion::class, 'empleado_id');
    }

    public function scopeActivo(Builder $query): Builder
    {
        return $query->where('activo', true);
    }
}
