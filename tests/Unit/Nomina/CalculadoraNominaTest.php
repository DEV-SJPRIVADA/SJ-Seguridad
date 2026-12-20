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

class CalculadoraNominaTest extends TestCase
{
    #[Test]
    public function turno_de_ano_nuevo_que_cruza_medianoche_clasifica_rn_rfd_y_rfn(): void
    {
        // Caso de aceptación (a): 1-ene-2026 18:00 a 06:00.
        // 18:00-19:00 festivo día (RFD 1h), 19:00-00:00 festivo noche (RFN 5h),
        // 00:00-06:00 del 2-ene (no festivo) noche (RN 6h).
        $resultado = $this->calcular(
            turnos: [new TurnoNomina('2026-01-01', '18:00', '06:00')],
            festivos: ['2026-01-01' => 'Año Nuevo'],
        );

        $this->assertSame(360, $resultado->sumatoria->categoria(CategoriaHora::Rn));
        $this->assertSame(60, $resultado->sumatoria->categoria(CategoriaHora::Rfd));
        $this->assertSame(300, $resultado->sumatoria->categoria(CategoriaHora::Rfn));
        $this->assertSame(720, $resultado->sumatoria->unidadesBasicas);
        $this->assertSame(0, $resultado->sumatoria->categoria(CategoriaHora::Hen));
        $this->assertSame(0, $resultado->sumatoria->categoria(CategoriaHora::Hed));
    }

    #[Test]
    public function el_dos_de_enero_no_es_festivo_y_su_noche_es_recargo_nocturno(): void
    {
        $resultado = $this->calcular(
            turnos: [new TurnoNomina('2026-01-02', '18:00', '06:00')],
            festivos: ['2026-01-01' => 'Año Nuevo'],
        );

        // 18:00-19:00 es día hábil (básica), 19:00-06:00 es noche (RN 11h).
        $this->assertSame(660, $resultado->sumatoria->categoria(CategoriaHora::Rn));
        $this->assertSame(720, $resultado->sumatoria->unidadesBasicas);
        $this->assertSame(0, $resultado->sumatoria->categoria(CategoriaHora::Rfd));
    }

    #[Test]
    public function el_ajuste_de_base_reparte_el_objetivo_semanal_antes_de_pagar_extras(): void
    {
        // 9 días hábiles de 12 horas = 108 h repartidas en A+B; cada semana
        // tiene su propio objetivo de 44 h, sin arrastre entre bloques.
        $dias = ['2026-01-05', '2026-01-06', '2026-01-07', '2026-01-08', '2026-01-09', '2026-01-10', '2026-01-12', '2026-01-13', '2026-01-14'];

        $turnos = array_map(
            static fn (string $dia): TurnoNomina => new TurnoNomina($dia, '06:00', '18:00'),
            $dias,
        );

        $resultado = $this->calcular(turnos: $turnos);

        // Semana 1 (5 al 10 de enero): 72 h trabajadas contra 44 h de base.
        // Semana 2 (12 al 14): 36 h trabajadas, por debajo de sus 44 h.
        $this->assertSame(44 * 60 + 36 * 60, $resultado->sumatoria->unidadesBasicas);
        $this->assertSame(28 * 60, $resultado->sumatoria->categoria(CategoriaHora::Hed));
    }

    #[Test]
    public function el_dia_quince_es_un_bloque_suelto_con_base_de_ocho_horas(): void
    {
        // Doce horas el 15 de enero (no domingo ni festivo): 8 h base y 4 h extra.
        $resultado = $this->calcular(
            turnos: [new TurnoNomina('2026-01-15', '06:00', '18:00')],
        );

        $this->assertSame(8 * 60, $resultado->sumatoria->unidadesBasicas);
        $this->assertSame(4 * 60, $resultado->sumatoria->categoria(CategoriaHora::Hed));
    }

    #[Test]
    public function tres_dias_de_novedad_descuentan_el_auxilio_de_transporte(): void
    {
        // Auxilio 249.095 / 30 * 12 días = 99.638.
        $resultado = $this->calcular(
            turnos: [],
            festivos: [],
            novedades: [
                new NovedadNomina('2026-01-05', 'INCAPACIDAD', true),
                new NovedadNomina('2026-01-06', 'INCAPACIDAD', true),
                new NovedadNomina('2026-01-07', 'INCAPACIDAD', true),
            ],
        );

        $this->assertSame(3, $resultado->diasNovedad);
        $this->assertSame(99638, $resultado->valores->auxilio);
    }

    #[Test]
    public function una_novedad_que_afecta_base_horas_excluye_el_dia_y_libera_su_parte_de_la_base(): void
    {
        // Cinco días laborables de 8 h en la semana A (5-9 de enero de 2026).
        // El 6 de enero tiene incapacidad que afecta la base: no se trabajan
        // sus 8 h y ese tiempo no debe convertirse en hora extra.
        $dias = ['2026-01-05', '2026-01-07', '2026-01-08', '2026-01-09'];

        $turnos = array_map(
            static fn (string $dia): TurnoNomina => new TurnoNomina($dia, '06:00', '14:00'),
            $dias,
        );

        // Turno que quedaría si el día no estuviera cubierto por la novedad.
        $turnos[] = new TurnoNomina('2026-01-06', '06:00', '14:00');

        $resultado = $this->calcular(
            turnos: $turnos,
            novedades: [
                new NovedadNomina('2026-01-06', 'INCAPACIDAD', true, afectaBaseHoras: true),
            ],
        );

        // 32 h base de los cuatro días trabajados; ninguna hora extra.
        $this->assertSame(32 * 60, $resultado->sumatoria->unidadesBasicas);
        $this->assertSame(0, $resultado->sumatoria->categoria(CategoriaHora::Hed));

        $dia = collect($resultado->dias)->firstWhere('fecha', '2026-01-06');
        $this->assertNotNull($dia);
        $this->assertSame(0, $dia->minutosTrabajados);
    }

    #[Test]
    public function una_novedad_que_afecta_salario_descuenta_dias_de_la_base_fija(): void
    {
        // Salario 2.300.000 / 30 días * 15 días = 1.150.000 sin novedades.
        // Con 2 días que afectan salario: 2.300.000 / 30 * 13 = 996.667.
        $resultado = $this->calcular(
            turnos: [],
            novedades: [
                new NovedadNomina('2026-01-05', 'AUSENCIA', true, afectaSalario: true),
                new NovedadNomina('2026-01-06', 'AUSENCIA', true, afectaSalario: true),
            ],
        );

        $this->assertSame(996667, $resultado->valores->salarioQuincena);
    }

    #[Test]
    public function una_novedad_sin_banderas_no_altera_la_base_ni_el_salario(): void
    {
        $resultado = $this->calcular(
            turnos: [new TurnoNomina('2026-01-05', '06:00', '14:00')],
            novedades: [
                new NovedadNomina('2026-01-06', 'COMISION', false),
            ],
        );

        $this->assertSame(8 * 60, $resultado->sumatoria->unidadesBasicas);
        $this->assertSame(1_150_000, $resultado->valores->salarioQuincena);
        $this->assertSame(0, $resultado->diasNovedad);
    }

    #[Test]
    public function el_modo_compatible_convierte_a_decimas_de_hora_con_redondeo_bancario(): void
    {
        // 20 minutos = 3.33 décimas -> 3; 33 minutos = 5.5 -> 6 (mitad al par).
        $resultado = $this->calcular(
            turnos: [
                new TurnoNomina('2026-01-05', '06:00', '06:20'),
                new TurnoNomina('2026-01-06', '06:00', '06:33'),
            ],
            modo: ModoCalculo::CompatibleExcel,
        );

        $this->assertSame(3 + 6, $resultado->sumatoria->unidadesBasicas);
    }

    #[Test]
    public function el_tvf_no_entra_al_ibc_aunque_constituya_salario(): void
    {
        $sinTvf = $this->calcular(turnos: [], tvf: 0);
        $conTvf = $this->calcular(turnos: [], tvf: 200_000);

        // El IBC solo toma salario, recargos y extras.
        $this->assertSame($sinTvf->valores->ibc, $conTvf->valores->ibc);
        // El TVF constitutivo sí suma al devengado y al neto.
        $this->assertSame($sinTvf->valores->tDev + 200_000, $conTvf->valores->tDev);
        $this->assertSame($sinTvf->valores->neto + 200_000, $conTvf->valores->neto);
    }

    /**
     * @param  list<TurnoNomina>  $turnos
     * @param  array<string, string>  $festivos
     * @param  list<NovedadNomina>  $novedades
     */
    private function calcular(
        array $turnos,
        array $festivos = [],
        array $novedades = [],
        ModoCalculo $modo = ModoCalculo::Exacto,
        int $tvf = 0,
    ): LiquidacionResultado {
        return (new CalculadoraNomina)->calcular(new LiquidacionInput(
            anio: 2026,
            mes: 1,
            quincena: Quincena::Primera,
            modo: $modo,
            empleado: new EmpleadoNomina(
                id: 1,
                cedula: '1089000028-PRUEBA',
                nombre: 'EMPLEADO DE PRUEBA',
                salario: 2_300_000,
                deduccionesFijasQuincena: 0,
            ),
            parametrosPorFecha: $this->parametrosDelMes(2026, 1),
            festivos: $festivos,
            turnos: $turnos,
            novedades: $novedades,
            tvf: $tvf,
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

    private function parametros(): ParametrosNomina
    {
        return new ParametrosNomina(
            diasBaseQuincena: 15,
            horasBaseSemana1: 44,
            horasBaseSemana2: 44,
            horasBaseSemana3: 44,
            horasBaseSemana4: 44,
            horasBaseDiaSuelto: 8,
            divisorHoras: 220,
            divisorDias: 30,
            nocturnoInicio: 19,
            nocturnoFin: 6,
            smmlv: 1_623_500,
            auxilioTransporte: 249_095,
            pctRn: '35',
            pctRfd: '80',
            pctRfn: '115',
            pctHed: '125',
            pctHen: '175',
            pctHefd: '205',
            pctHefn: '255',
            pctSalud: '4',
            pctPension: '4',
            ibcPisoSmmlv: '1',
            ibcTopeSmmlv: '25',
            tvfConstitutivoSalario: true,
        );
    }
}
