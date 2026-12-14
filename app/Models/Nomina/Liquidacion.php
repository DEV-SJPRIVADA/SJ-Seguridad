<?php

namespace App\Models\Nomina;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Liquidacion extends Model
{
    public const TIPO_USO_VALIDACION = 'validacion';

    public const TIPO_USO_OFICIAL = 'oficial';

    protected $table = 'nomina_liquidaciones';

    protected $fillable = [
        'empleado_id',
        'anio',
        'mes',
        'quincena',
        'tipo_uso',
        'area_key',
        'programacion_id',
        'programacion_nombre',
        'modo_calculo',
        'salario_base',
        'salario_quincena',
        'dias_base',
        'horas_total',
        'horas_basicas',
        'horas_rn',
        'horas_rfd',
        'horas_rfn',
        'horas_hed',
        'horas_hen',
        'horas_hefd',
        'horas_hefn',
        'valor_rn',
        'valor_rfd',
        'valor_rfn',
        'valor_hed',
        'valor_hen',
        'valor_hefd',
        'valor_hefn',
        'total_recargos',
        'total_extras',
        't_dev',
        'auxilio',
        'tvf',
        'dias_novedad',
        'ibc',
        'salud',
        'pension',
        'otras_deducciones',
        'neto',
        'parametros_snapshot',
        'detalle_json',
        'calculado_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'mes' => 'integer',
            'quincena' => 'integer',
            'programacion_id' => 'integer',
            'salario_base' => 'integer',
            'salario_quincena' => 'integer',
            'dias_base' => 'integer',
            'horas_total' => 'integer',
            'horas_basicas' => 'integer',
            'horas_rn' => 'integer',
            'horas_rfd' => 'integer',
            'horas_rfn' => 'integer',
            'horas_hed' => 'integer',
            'horas_hen' => 'integer',
            'horas_hefd' => 'integer',
            'horas_hefn' => 'integer',
            'valor_rn' => 'integer',
            'valor_rfd' => 'integer',
            'valor_rfn' => 'integer',
            'valor_hed' => 'integer',
            'valor_hen' => 'integer',
            'valor_hefd' => 'integer',
            'valor_hefn' => 'integer',
            'total_recargos' => 'integer',
            'total_extras' => 'integer',
            't_dev' => 'integer',
            'auxilio' => 'integer',
            'tvf' => 'integer',
            'dias_novedad' => 'integer',
            'ibc' => 'integer',
            'salud' => 'integer',
            'pension' => 'integer',
            'otras_deducciones' => 'integer',
            'neto' => 'integer',
            'parametros_snapshot' => 'array',
            'detalle_json' => 'array',
            'calculado_at' => 'datetime',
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

    public function scopeValidaciones(Builder $query): Builder
    {
        return $query->where('tipo_uso', self::TIPO_USO_VALIDACION);
    }

    public function scopeOficiales(Builder $query): Builder
    {
        return $query->where('tipo_uso', self::TIPO_USO_OFICIAL);
    }
}
