<?php

namespace App\Services\Nomina\Dto;

/**
 * Consolidado de quincena 1 + quincena 2.
 */
final class ResultadoMes
{
    public function __construct(
        public readonly int $anio,
        public readonly int $mes,
        public readonly EmpleadoNomina $empleado,
        public readonly LiquidacionResultado $primera,
        public readonly LiquidacionResultado $segunda,
        public readonly int $netoTotal,
        public readonly int $recargosExtrasTotal,
        public readonly int $tDevTotal,
        public readonly int $auxilioTotal,
        public readonly int $tvfTotal,
        public readonly int $deduccionesTotal,
    ) {}
}
