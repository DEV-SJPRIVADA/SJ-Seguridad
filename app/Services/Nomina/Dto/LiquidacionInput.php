<?php

namespace App\Services\Nomina\Dto;

use App\Enums\Nomina\ModoCalculo;
use App\Enums\Nomina\Quincena;
use App\Enums\Nomina\TipoUso;

/**
 * Entrada completa del motor puro.
 *
 * `parametrosPorFecha` debe incluir todos los días usados por los turnos, aun
 * los que caen en el mes siguiente por un cruce de medianoche.
 */
final class LiquidacionInput
{
    /**
     * @param  array<string, ParametrosNomina>  $parametrosPorFecha
     * @param  array<string, string>  $festivos  Fecha => nombre
     * @param  list<TurnoNomina>  $turnos
     * @param  list<NovedadNomina>  $novedades
     */
    public function __construct(
        public readonly int $anio,
        public readonly int $mes,
        public readonly Quincena $quincena,
        public readonly ModoCalculo $modo,
        public readonly EmpleadoNomina $empleado,
        public readonly array $parametrosPorFecha,
        public readonly array $festivos,
        public readonly array $turnos,
        public readonly array $novedades = [],
        public readonly int $tvf = 0,
        public readonly ?string $areaKey = null,
        public readonly TipoUso $tipoUso = TipoUso::Validacion,
        /** @var list<string> Advertencias que ya trae el llamador (p. ej. salario parcial). */
        public readonly array $advertencias = [],
        /**
         * Días del periodo sin salario vigente (ingreso a mitad de quincena o
         * cambio de salario). Reducen los días base del salario de la quincena.
         *
         * @var list<string>
         */
        public readonly array $fechasSinSalario = [],
    ) {}
}
