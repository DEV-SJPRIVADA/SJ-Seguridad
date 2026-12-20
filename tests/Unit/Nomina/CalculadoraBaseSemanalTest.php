<?php

namespace Tests\Unit\Nomina;

use App\Enums\Nomina\CategoriaHora;
use App\Enums\Nomina\ModoCalculo;
use App\Enums\Nomina\Quincena;
use App\Services\Nomina\CalculadoraNomina;
use App\Services\Nomina\Dto\EmpleadoNomina;
use App\Services\Nomina\Dto\LiquidacionInput;
use App\Services\Nomina\Dto\LiquidacionResultado;
use App\Services\Nomina\Dto\NovedadNomina;
use App\Services\Nomina\Dto\ParametrosNomina;
use App\Services\Nomina\Dto\TurnoNomina;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Base semanal por bloque e IBC en múltiplos de SMMLV.
 *
 * La regresión principal reproduce la hoja del simulador para GUARDA 3 en la
 * primera quincena de diciembre de 2026: 42 h de base por semana, sin
 * arrastrar horas de una semana a la otra.
 */
class CalculadoraBaseSemanalTest extends TestCase
{
    #[Test]
    public function la_base_se_reinicia_por_semana_y_reproduce_la_hoja_de_diciembre(): void
    {
        $resultado = $this->calcularDiciembre($this->turnosGuarda3());

        $sumatoria = $resultado->sumatoria;

        $this->assertSame(84 * 60, $sumatoria->unidadesBasicas);
        $this->assertSame(28 * 60, $sumatoria->categoria(CategoriaHora::Rn));
        $this->assertSame(8 * 60, $sumatoria->categoria(CategoriaHora::Rfd));
        $this->assertSame(10 * 60, $sumatoria->categoria(CategoriaHora::Rfn));
        $this->assertSame(2 * 60, $sumatoria->categoria(CategoriaHora::Hed));
        $this->assertSame(22 * 60, $sumatoria->categoria(CategoriaHora::Hen));
        $this->assertSame(6 * 60, $sumatoria->categoria(CategoriaHora::Hefd));
        $this->assertSame(6 * 60, $sumatoria->categoria(CategoriaHora::Hefn));
    }

    #[Test]
    public function cada_bloque_liquida_su_propio_objetivo_y_no_hereda_de_la_semana_anterior(): void
    {
        $resultado = $this->calcularDiciembre($this->turnosGuarda3());

        $porCodigo = [];

        foreach ($resultado->bloques as $bloque) {
            $porCodigo[$bloque->codigo] = $bloque;
        }

        // Ambas semanas consumen exactamente su presupuesto de 42 h.
        $this->assertSame(42 * 60, $porCodigo['A']->unidadesBasicas);
        $this->assertSame(42 * 60, $porCodigo['B']->unidadesBasicas);
        $this->assertSame(42 * 60, $porCodigo['A']->objetivoUnidades);
        $this->assertSame(42 * 60, $porCodigo['B']->objetivoUnidades);
    }

    #[Test]
    public function el_excedente_de_una_semana_no_se_descuenta_de_la_siguiente(): void
    {
        // Semana 1: los siete días con turno de 12 h = 84 h contra 42 h de base.
        // Semana 2: solo dos días de 12 h = 24 h, por debajo de su base.
        $turnos = [];

        for ($dia = 1; $dia <= 7; $dia++) {
            $turnos[] = new TurnoNomina(sprintf('2026-12-%02d', $dia), '06:00', '18:00');
        }

        $turnos[] = new TurnoNomina('2026-12-08', '06:00', '18:00');
        $turnos[] = new TurnoNomina('2026-12-09', '06:00', '18:00');

        $resultado = $this->calcularDiciembre($turnos);

        // 42 h base de la semana 1 + 24 h base de la semana 2.
        $this->assertSame(66 * 60, $resultado->sumatoria->unidadesBasicas);

        // Semana 1: 84 h trabajadas contra su base de 42 h -> 42 h extra.
        // El domingo 6 aporta 12 h festivas; el resto (30 h) es extra diurna.
        $this->assertSame(42 * 60, $resultado->sumatoria->totalExtras());
        $this->assertSame(30 * 60, $resultado->sumatoria->categoria(CategoriaHora::Hed));
        $this->assertSame(12 * 60, $resultado->sumatoria->categoria(CategoriaHora::Hefd));
        // La semana 2 no genera extras: sus 24 h caben en su propio objetivo.
        $this->assertSame(0, $resultado->sumatoria->categoria(CategoriaHora::Hen));
    }

    #[Test]
    public function una_novedad_que_afecta_la_base_descuenta_solo_su_semana(): void
    {
        // Dos días de 12 h en cada semana, con el 2 de diciembre incapacitado.
        $turnos = [
            new TurnoNomina('2026-12-01', '06:00', '18:00'),
            new TurnoNomina('2026-12-02', '06:00', '18:00'),
            new TurnoNomina('2026-12-08', '06:00', '18:00'),
            new TurnoNomina('2026-12-09', '06:00', '18:00'),
        ];

        $resultado = $this->calcularDiciembre($turnos, [
            new NovedadNomina('2026-12-02', 'INCAPACIDAD', true, afectaBaseHoras: true),
        ]);

        $porCodigo = [];

        foreach ($resultado->bloques as $bloque) {
            $porCodigo[$bloque->codigo] = $bloque;
        }

        // La novedad del 2 de diciembre pertenece al bloque A; la semana 2
        // conserva su objetivo completo de 42 h.
        $this->assertSame(42 * 60, $porCodigo['B']->objetivoUnidades);
        $this->assertSame(12 * 60, $porCodigo['A']->unidadesBasicas);
        $this->assertSame(24 * 60, $porCodigo['B']->unidadesBasicas);
        $this->assertSame(0, $resultado->sumatoria->categoria(CategoriaHora::Hed));
    }

    #[Test]
    public function un_dia_sin_turnos_ni_novedad_se_marca_como_descanso(): void
    {
        $resultado = $this->calcularDiciembre($this->turnosGuarda3());

        $descansos = array_values(array_map(
            static fn ($dia): string => $dia->fecha,
            array_filter($resultado->dias, static fn ($dia): bool => $dia->esDescanso),
        ));

        $this->assertSame(
            ['2026-12-03', '2026-12-04', '2026-12-09', '2026-12-10', '2026-12-15'],
            $descansos,
        );
    }

    #[Test]
    public function el_ibc_usa_el_devengado_cuando_esta_entre_el_piso_y_el_tope(): void
    {
        $resultado = $this->calcularDiciembre($this->turnosGuarda3());

        $valores = $resultado->valores;
        $devengado = $valores->salarioQuincena + $valores->totalRecargos + $valores->totalExtras;

        $this->assertSame($devengado, $valores->ibc);
        $this->assertSame(68135, $valores->salud);
        $this->assertSame(68135, $valores->pension);
    }

    #[Test]
    public function el_ibc_respeta_el_piso_de_un_smmlv_por_quincena(): void
    {
        // Salario 500.000: el devengado (250.000) queda bajo el piso.
        $resultado = $this->calcularDiciembre([], [], salario: 500_000);

        // Piso = 1.750.905 * 15 / 30 = 875.452,5 -> 875.453.
        $this->assertSame(875_453, $resultado->valores->ibc);
    }

    #[Test]
    public function el_ibc_respeta_el_tope_de_veinticinco_smmlv_por_quincena(): void
    {
        // Salario 50.000.000: el devengado (25.000.000) supera el tope.
        $resultado = $this->calcularDiciembre([], [], salario: 50_000_000);

        // Tope = 25 * 1.750.905 * 15 / 30 = 21.886.312,5 -> 21.886.313.
        $this->assertSame(21_886_313, $resultado->valores->ibc);
    }

    /**
     * Turnos de la hoja del simulador para GUARDA 3 en la Q1 de diciembre.
     *
     * @return list<TurnoNomina>
     */
    private function turnosGuarda3(): array
    {
        return [
            new TurnoNomina('2026-12-01', '18:00', '06:00'),
            new TurnoNomina('2026-12-02', '18:00', '06:00'),
            new TurnoNomina('2026-12-05', '06:00', '18:00'),
            new TurnoNomina('2026-12-06', '06:00', '18:00'),
            new TurnoNomina('2026-12-07', '18:00', '06:00'),
            new TurnoNomina('2026-12-08', '18:00', '06:00'),
            new TurnoNomina('2026-12-11', '06:00', '18:00'),
            new TurnoNomina('2026-12-12', '06:00', '18:00'),
            new TurnoNomina('2026-12-13', '18:00', '06:00'),
            new TurnoNomina('2026-12-14', '18:00', '06:00'),
        ];
    }

    /**
     * @param  list<TurnoNomina>  $turnos
     * @param  list<NovedadNomina>  $novedades
     */
    private function calcularDiciembre(array $turnos, array $novedades = [], int $salario = 1_750_905): LiquidacionResultado
    {
        return (new CalculadoraNomina)->calcular(new LiquidacionInput(
            anio: 2026,
            mes: 12,
            quincena: Quincena::Primera,
            modo: ModoCalculo::Exacto,
            empleado: new EmpleadoNomina(
                id: 1,
                cedula: '3',
                nombre: 'GUARDA 3',
                salario: $salario,
                deduccionesFijasQuincena: 0,
            ),
            parametrosPorFecha: $this->parametrosDelMes(2026, 12),
            festivos: ['2026-12-08' => 'Inmaculada Concepción'],
            turnos: $turnos,
            novedades: $novedades,
        ));
    }

    /**
     * @return array<string, ParametrosNomina>
     */
    private function parametrosDelMes(int $anio, int $mes): array
    {
        $inicio = CarbonImmutable::create($anio, $mes, 1);
        $fin = $inicio->endOfMonth();
        $mapa = [];
        $cursor = $inicio->copy();

        while ($cursor->lessThanOrEqualTo($fin)) {
            $mapa[$cursor->toDateString()] = $this->parametros();

            $cursor = $cursor->addDay();
        }

        return $mapa;
    }

    /**
     * Parámetros vigentes desde diciembre de 2026 (42 h semanales, divisor 210).
     */
    private function parametros(): ParametrosNomina
    {
        return new ParametrosNomina(
            diasBaseQuincena: 15,
            horasBaseSemana1: 42,
            horasBaseSemana2: 42,
            horasBaseSemana3: 42,
            horasBaseSemana4: 42,
            horasBaseDiaSuelto: 8,
            divisorHoras: 210,
            divisorDias: 30,
            nocturnoInicio: 19,
            nocturnoFin: 6,
            smmlv: 1_750_905,
            auxilioTransporte: 249_095,
            pctRn: '35',
            pctRfd: '90',
            pctRfn: '125',
            pctHed: '125',
            pctHen: '175',
            pctHefd: '215',
            pctHefn: '265',
            pctSalud: '4',
            pctPension: '4',
            ibcPisoSmmlv: '1',
            ibcTopeSmmlv: '25',
            tvfConstitutivoSalario: true,
        );
    }
}
