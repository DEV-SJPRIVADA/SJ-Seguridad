<?php

namespace App\Services\Nomina\Dto;

use App\Enums\Nomina\ModoCalculo;
use App\Enums\Nomina\Quincena;
use App\Enums\Nomina\TipoUso;

final class LiquidacionResultado
{
    /**
     * @param  list<DiaLiquidado>  $dias
     * @param  list<BloqueLiquidado>  $bloques
     * @param  list<string>  $advertencias
     * @param  array<string, mixed>  $parametrosSnapshot
     */
    public function __construct(
        public readonly int $anio,
        public readonly int $mes,
        public readonly Quincena $quincena,
        public readonly ModoCalculo $modo,
        public readonly EmpleadoNomina $empleado,
        public readonly array $dias,
        public readonly array $bloques,
        public readonly ResumenCategorias $sumatoria,
        public readonly ResumenCategorias $liquidado,
        public readonly int $diasNovedad,
        public readonly ValoresLiquidacion $valores,
        public readonly array $advertencias = [],
        public readonly array $parametrosSnapshot = [],
        public readonly ?string $areaKey = null,
        public readonly TipoUso $tipoUso = TipoUso::Validacion,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'anio' => $this->anio,
            'mes' => $this->mes,
            'quincena' => $this->quincena->value,
            'quincena_label' => $this->quincena->label(),
            'modo' => $this->modo->value,
            'tipo_uso' => $this->tipoUso->value,
            'area_key' => $this->areaKey,
            'empleado' => [
                'id' => $this->empleado->id,
                'cedula' => $this->empleado->cedula,
                'nombre' => $this->empleado->nombre,
                'salario' => $this->empleado->salario,
                'deducciones_fijas_quincena' => $this->empleado->deduccionesFijasQuincena,
            ],
            'dias' => array_map(fn (DiaLiquidado $dia): array => $dia->toArray($this->modo), $this->dias),
            'bloques' => array_map(fn (BloqueLiquidado $bloque): array => $bloque->toArray($this->modo), $this->bloques),
            'sumatoria' => $this->sumatoria->toArray(),
            'liquidado' => $this->liquidado->toArray(),
            'dias_novedad' => $this->diasNovedad,
            'valores' => $this->valores->toArray(),
            'advertencias' => $this->advertencias,
        ];
    }
}
