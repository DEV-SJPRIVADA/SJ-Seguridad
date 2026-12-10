<?php

namespace App\Models\Nomina;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmpleadoSalario extends Model
{
    protected $table = 'nomina_empleado_salarios';

    protected $fillable = [
        'empleado_id',
        'salario',
        'deducciones_fijas_quincena',
        'vigente_desde',
        'vigente_hasta',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'salario' => 'integer',
            'deducciones_fijas_quincena' => 'integer',
            'vigente_desde' => 'date',
            'vigente_hasta' => 'date',
        ];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeVigenteEn(Builder $query, string $fecha): Builder
    {
        return $query->whereDate('vigente_desde', '<=', $fecha)
            ->where(function (Builder $inner) use ($fecha): void {
                $inner->whereNull('vigente_hasta')
                    ->orWhereDate('vigente_hasta', '>=', $fecha);
            });
    }
}
