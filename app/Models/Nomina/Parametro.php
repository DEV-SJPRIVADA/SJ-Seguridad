<?php

namespace App\Models\Nomina;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Parametro extends Model
{
    protected $table = 'nomina_parametros';

    protected $fillable = [
        'vigente_desde',
        'vigente_hasta',
        'dias_base_quincena',
        'horas_base_semana_1',
        'horas_base_semana_2',
        'horas_base_semana_3',
        'horas_base_semana_4',
        'horas_base_dia_suelto',
        'divisor_horas',
        'divisor_dias',
        'nocturno_inicio',
        'nocturno_fin',
        'smmlv',
        'auxilio_transporte',
        'pct_rn',
        'pct_rfd',
        'pct_rfn',
        'pct_hed',
        'pct_hen',
        'pct_hefd',
        'pct_hefn',
        'pct_salud',
        'pct_pension',
        'ibc_piso_smmlv',
        'ibc_tope_smmlv',
        'tvf_constitutivo_salario',
        'redondeo_modo',
        'notas',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'vigente_desde' => 'date',
            'vigente_hasta' => 'date',
            'dias_base_quincena' => 'integer',
            'horas_base_semana_1' => 'integer',
            'horas_base_semana_2' => 'integer',
            'horas_base_semana_3' => 'integer',
            'horas_base_semana_4' => 'integer',
            'horas_base_dia_suelto' => 'integer',
            'divisor_horas' => 'integer',
            'divisor_dias' => 'integer',
            'nocturno_inicio' => 'integer',
            'nocturno_fin' => 'integer',
            'smmlv' => 'integer',
            'auxilio_transporte' => 'integer',
            'pct_rn' => 'decimal:2',
            'pct_rfd' => 'decimal:2',
            'pct_rfn' => 'decimal:2',
            'pct_hed' => 'decimal:2',
            'pct_hen' => 'decimal:2',
            'pct_hefd' => 'decimal:2',
            'pct_hefn' => 'decimal:2',
            'pct_salud' => 'decimal:2',
            'pct_pension' => 'decimal:2',
            'ibc_piso_smmlv' => 'decimal:2',
            'ibc_tope_smmlv' => 'decimal:2',
            'tvf_constitutivo_salario' => 'boolean',
        ];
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
