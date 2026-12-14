<?php

namespace App\Services\Nomina;

use App\Enums\Nomina\ModoCalculo;
use App\Enums\Nomina\Quincena;
use App\Enums\Nomina\TipoUso;
use App\Services\Nomina\Dto\EmpleadoNomina;
use App\Services\Nomina\Dto\LiquidacionInput;
use App\Services\Nomina\Dto\LiquidacionResultado;
use App\Services\Nomina\Dto\NovedadNomina;
use App\Services\Nomina\Dto\ParametrosNomina;
use App\Services\Nomina\Dto\ResultadoMes;
use App\Services\Nomina\Dto\TurnoNomina;

/**
 * Calcula las dos quincenas de un mes y su consolidado.
 *
 * El TVF se recibe por quincena y nunca se replica. Las deducciones fijas las
 * decide `ValoradorHoras` según el modo.
 */
final class CalculadoraMes
{
    public function __construct(private readonly CalculadoraNomina $calculadora = new CalculadoraNomina) {}

    /**
     * @param  array<string, ParametrosNomina>  $parametrosPorFecha
     * @param  array<string, string>  $festivos
     * @param  list<TurnoNomina>  $turnos
     * @param  list<NovedadNomina>  $novedades
     */
    public function calcular(
        int $anio,
        int $mes,
        ModoCalculo $modo,
        EmpleadoNomina $empleado,
        array $parametrosPorFecha,
        array $festivos,
        array $turnos,
        array $novedades,
        int $tvfPrimera = 0,
        int $tvfSegunda = 0,
        ?string $areaKey = null,
        TipoUso $tipoUso = TipoUso::Validacion,
        array $fechasSinSalario = [],
    ): ResultadoMes {
        $primera = $this->calcularQuincena(
            anio: $anio,
            mes: $mes,
            quincena: Quincena::Primera,
            modo: $modo,
            empleado: $empleado,
            parametrosPorFecha: $parametrosPorFecha,
            festivos: $festivos,
            turnos: $this->filtrarQuincena($turnos, Quincena::Primera),
            novedades: $this->filtrarQuincena($novedades, Quincena::Primera),
            tvf: $tvfPrimera,
            areaKey: $areaKey,
            tipoUso: $tipoUso,
            fechasSinSalario: $fechasSinSalario,
        );

        $segunda = $this->calcularQuincena(
            anio: $anio,
            mes: $mes,
            quincena: Quincena::Segunda,
            modo: $modo,
            empleado: $empleado,
            parametrosPorFecha: $parametrosPorFecha,
            festivos: $festivos,
            turnos: $this->filtrarQuincena($turnos, Quincena::Segunda),
            novedades: $this->filtrarQuincena($novedades, Quincena::Segunda),
            tvf: $tvfSegunda,
            areaKey: $areaKey,
            tipoUso: $tipoUso,
            fechasSinSalario: $fechasSinSalario,
        );

        $deducciones = $primera->valores->salud + $primera->valores->pension + $primera->valores->otrasDeducciones
            + $segunda->valores->salud + $segunda->valores->pension + $segunda->valores->otrasDeducciones;

        return new ResultadoMes(
            anio: $anio,
            mes: $mes,
            empleado: $empleado,
            primera: $primera,
            segunda: $segunda,
            netoTotal: $primera->valores->neto + $segunda->valores->neto,
            recargosExtrasTotal: $primera->valores->totalRecargos + $primera->valores->totalExtras
                + $segunda->valores->totalRecargos + $segunda->valores->totalExtras,
            tDevTotal: $primera->valores->tDev + $segunda->valores->tDev,
            auxilioTotal: $primera->valores->auxilio + $segunda->valores->auxilio,
            tvfTotal: $primera->valores->tvf + $segunda->valores->tvf,
            deduccionesTotal: $deducciones,
        );
    }

    /**
     * @param  array<string, ParametrosNomina>  $parametrosPorFecha
     * @param  array<string, string>  $festivos
     * @param  list<TurnoNomina>  $turnos
     * @param  list<NovedadNomina>  $novedades
     */
    private function calcularQuincena(
        int $anio,
        int $mes,
        Quincena $quincena,
        ModoCalculo $modo,
        EmpleadoNomina $empleado,
        array $parametrosPorFecha,
        array $festivos,
        array $turnos,
        array $novedades,
        int $tvf,
        ?string $areaKey,
        TipoUso $tipoUso,
        array $fechasSinSalario = [],
    ): LiquidacionResultado {
        // Solo los días de esta quincena descuentan salario base.
        $sinSalarioQuincena = array_values(array_filter(
            $fechasSinSalario,
            static fn (string $fecha): bool => $quincena->contieneDia((int) substr($fecha, 8, 2)),
        ));

        return $this->calculadora->calcular(new LiquidacionInput(
            anio: $anio,
            mes: $mes,
            quincena: $quincena,
            modo: $modo,
            empleado: $empleado,
            parametrosPorFecha: $parametrosPorFecha,
            festivos: $festivos,
            turnos: $turnos,
            novedades: $novedades,
            tvf: $tvf,
            areaKey: $areaKey,
            tipoUso: $tipoUso,
            fechasSinSalario: $sinSalarioQuincena,
        ));
    }

    /**
     * @template T of TurnoNomina|NovedadNomina
     *
     * @param  list<T>  $items
     * @return list<T>
     */
    private function filtrarQuincena(array $items, Quincena $quincena): array
    {
        return array_values(array_filter(
            $items,
            static function (TurnoNomina|NovedadNomina $item) use ($quincena): bool {
                $dia = (int) substr($item->fecha, 8, 2);

                return $quincena === Quincena::Primera ? $dia <= 15 : $dia >= 16;
            },
        ));
    }
}
