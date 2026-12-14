<?php

namespace App\Services\Nomina;

use App\Enums\Nomina\ModoCalculo;
use App\Enums\Nomina\Quincena;
use App\Enums\Nomina\TipoUso;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\EmpleadoSalario;
use App\Models\Nomina\Festivo;
use App\Models\Nomina\Liquidacion;
use App\Models\Nomina\Novedad;
use App\Models\Nomina\Parametro;
use App\Models\Nomina\Turno;
use App\Models\Nomina\TvfQuincena;
use App\Services\Nomina\Dto\EmpleadoNomina;
use App\Services\Nomina\Dto\LiquidacionResultado;
use App\Services\Nomina\Dto\NovedadNomina;
use App\Services\Nomina\Dto\ParametrosNomina;
use App\Services\Nomina\Dto\ResultadoMes;
use App\Services\Nomina\Dto\TurnoNomina;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Adaptador entre la base de datos y el motor puro.
 *
 * Toda la aritmética vive en `CalculadoraMes`; esta clase solo carga datos,
 * arma los DTO y, si se le pide, guarda el resultado.
 */
final class LiquidadorNomina
{
    public function __construct(
        private readonly CalculadoraMes $calculadora = new CalculadoraMes,
    ) {}

    public function calcular(
        int $empleadoId,
        int $anio,
        int $mes,
        ModoCalculo $modo = ModoCalculo::Exacto,
        TipoUso $tipoUso = TipoUso::Validacion,
        ?string $areaKey = null,
        bool $guardar = false,
        ?int $userId = null,
        ?int $programacionId = null,
        ?string $programacionNombre = null,
    ): ResultadoMes {
        $empleado = Empleado::query()->findOrFail($empleadoId);

        $inicio = CarbonImmutable::create($anio, $mes, 1, 0, 0, 0, 'America/Bogota');
        $fin = $inicio->endOfMonth();

        // Salario que rige en el periodo: un ingreso a mitad de mes ya no se rechaza.
        $salario = $this->salarioDelPeriodo($empleado, $inicio, $fin);

        if (! $salario instanceof EmpleadoSalario) {
            throw new \RuntimeException("El empleado {$empleado->cedula} no tiene salario vigente para el periodo.");
        }

        // Días anteriores a la vigencia: no pagan salario base en su quincena.
        $fechasSinSalario = $this->fechasSinSalario($salario, $inicio, $fin);

        $parametrosPorFecha = $this->parametrosPorFecha($inicio, $fin);

        if ($parametrosPorFecha === []) {
            throw new \RuntimeException('No hay parámetros de nómina configurados para el periodo.');
        }

        $festivos = $this->festivos($inicio->year, $inicio->month);
        $turnos = $this->turnos($empleadoId, $inicio, $fin);
        $novedades = $this->novedades($empleadoId, $inicio, $fin);
        $tvf = $this->tvf($empleadoId, $anio, $mes);

        $resultado = $this->calculadora->calcular(
            anio: $anio,
            mes: $mes,
            modo: $modo,
            empleado: new EmpleadoNomina(
                id: $empleado->id,
                cedula: $empleado->cedula,
                nombre: $empleado->nombre,
                salario: $salario->salario,
                deduccionesFijasQuincena: $salario->deducciones_fijas_quincena,
            ),
            parametrosPorFecha: $parametrosPorFecha,
            festivos: $festivos,
            turnos: $turnos,
            novedades: $novedades,
            tvfPrimera: $tvf[Quincena::Primera->value] ?? 0,
            tvfSegunda: $tvf[Quincena::Segunda->value] ?? 0,
            areaKey: $areaKey,
            tipoUso: $tipoUso,
            fechasSinSalario: $fechasSinSalario,
        );

        if ($guardar) {
            DB::transaction(function () use ($resultado, $modo, $tipoUso, $areaKey, $userId, $programacionId, $programacionNombre): void {
                $this->guardarQuincena($resultado->primera, $modo, $tipoUso, $areaKey, $userId, $programacionId, $programacionNombre);
                $this->guardarQuincena($resultado->segunda, $modo, $tipoUso, $areaKey, $userId, $programacionId, $programacionNombre);
            });
        }

        return $resultado;
    }

    private function guardarQuincena(
        LiquidacionResultado $resultado,
        ModoCalculo $modo,
        TipoUso $tipoUso,
        ?string $areaKey,
        ?int $userId,
        ?int $programacionId = null,
        ?string $programacionNombre = null,
    ): void {
        $valores = $resultado->valores;
        $minutos = $this->minutosPorCategoria($resultado);

        // Conflicto entre áreas: si la liquidación del periodo ya la registró
        // otra área, no se sobrescribe. Dentro de la misma área se actualiza.
        $existente = Liquidacion::query()
            ->where('empleado_id', $resultado->empleado->id)
            ->where('anio', $resultado->anio)
            ->where('mes', $resultado->mes)
            ->where('quincena', $resultado->quincena->value)
            ->where('tipo_uso', $tipoUso->value)
            ->first();

        if ($existente instanceof Liquidacion) {
            $areaExistente = (string) ($existente->area_key ?? '');
            $areaNueva = (string) ($areaKey ?? '');

            if ($areaExistente !== '' && $areaNueva !== '' && $areaExistente !== $areaNueva) {
                $autor = $existente->createdBy?->name ?? 'otro usuario';

                throw new \RuntimeException(sprintf(
                    'La liquidación de %s para %d-Q%d ya fue validada por el área %s (%s). '
                    .'No se sobrescribe entre áreas.',
                    $resultado->empleado->nombre,
                    $resultado->anio,
                    $resultado->quincena->value,
                    (string) (config("access.areas.{$areaExistente}") ?? $areaExistente),
                    $autor,
                ));
            }
        }

        Liquidacion::query()->updateOrCreate(
            [
                'empleado_id' => $resultado->empleado->id,
                'anio' => $resultado->anio,
                'mes' => $resultado->mes,
                'quincena' => $resultado->quincena->value,
                'tipo_uso' => $tipoUso->value,
            ],
            [
                'area_key' => $areaKey,
                'programacion_id' => $programacionId,
                'programacion_nombre' => $programacionNombre,
                'modo_calculo' => $modo->value,
                'salario_base' => $valores->salarioBase,
                'salario_quincena' => $valores->salarioQuincena,
                'dias_base' => (int) ($resultado->parametrosSnapshot['dias_base_quincena'] ?? 15),
                'horas_total' => $minutos['total'],
                'horas_basicas' => $minutos['basicas'],
                'horas_rn' => $minutos['rn'],
                'horas_rfd' => $minutos['rfd'],
                'horas_rfn' => $minutos['rfn'],
                'horas_hed' => $minutos['hed'],
                'horas_hen' => $minutos['hen'],
                'horas_hefd' => $minutos['hefd'],
                'horas_hefn' => $minutos['hefn'],
                'valor_rn' => $valores->valorRn,
                'valor_rfd' => $valores->valorRfd,
                'valor_rfn' => $valores->valorRfn,
                'valor_hed' => $valores->valorHed,
                'valor_hen' => $valores->valorHen,
                'valor_hefd' => $valores->valorHefd,
                'valor_hefn' => $valores->valorHefn,
                'total_recargos' => $valores->totalRecargos,
                'total_extras' => $valores->totalExtras,
                't_dev' => $valores->tDev,
                'auxilio' => $valores->auxilio,
                'tvf' => $valores->tvf,
                'dias_novedad' => $valores->diasNovedad,
                'ibc' => $valores->ibc,
                'salud' => $valores->salud,
                'pension' => $valores->pension,
                'otras_deducciones' => $valores->otrasDeducciones,
                'neto' => $valores->neto,
                'parametros_snapshot' => $resultado->parametrosSnapshot,
                'detalle_json' => $resultado->toArray(),
                'calculado_at' => now(),
                'created_by' => $userId,
                'updated_by' => $userId,
            ],
        );
    }

    /**
     * Suma minutos por categoría a partir de los segmentos explicables.
     *
     * @return array{total:int, basicas:int, rn:int, rfd:int, rfn:int, hed:int, hen:int, hefd:int, hefn:int}
     */
    private function minutosPorCategoria(LiquidacionResultado $resultado): array
    {
        $acumulado = [
            'total' => 0,
            'basicas' => 0,
            'rn' => 0,
            'rfd' => 0,
            'rfn' => 0,
            'hed' => 0,
            'hen' => 0,
            'hefd' => 0,
            'hefn' => 0,
        ];

        foreach ($resultado->dias as $dia) {
            foreach ($dia->segmentos as $segmento) {
                $acumulado['total'] += $segmento->minutos;

                if ($segmento->esBase) {
                    $acumulado['basicas'] += $segmento->minutos;
                }

                $categoria = $segmento->categoria?->value;

                if ($categoria !== null && isset($acumulado[$categoria])) {
                    $acumulado[$categoria] += $segmento->minutos;
                }
            }
        }

        return $acumulado;
    }

    /**
     * @return array<string, ParametrosNomina>
     */
    private function parametrosPorFecha(CarbonImmutable $inicio, CarbonImmutable $fin): array
    {
        $registros = Parametro::query()->orderBy('vigente_desde')->get()->all();

        $mapa = [];
        $cursor = $inicio->copy()->subDay();

        while ($cursor->lessThanOrEqualTo($fin->copy()->addDays(2))) {
            $vigente = null;

            foreach ($registros as $registro) {
                if ($registro->vigente_desde->toDateString() <= $cursor->toDateString()) {
                    $vigente = $registro;

                    continue;
                }

                break;
            }

            if ($vigente instanceof Parametro) {
                $mapa[$cursor->toDateString()] = $this->aParametrosDto($vigente);
            }

            $cursor = $cursor->addDay();
        }

        return $mapa;
    }

    private function aParametrosDto(Parametro $modelo): ParametrosNomina
    {
        return new ParametrosNomina(
            diasBaseQuincena: $modelo->dias_base_quincena,
            horasBaseSemana1: $modelo->horas_base_semana_1,
            horasBaseSemana2: $modelo->horas_base_semana_2,
            horasBaseSemana3: $modelo->horas_base_semana_3,
            horasBaseSemana4: $modelo->horas_base_semana_4,
            horasBaseDiaSuelto: $modelo->horas_base_dia_suelto,
            divisorHoras: $modelo->divisor_horas,
            divisorDias: $modelo->divisor_dias,
            nocturnoInicio: $modelo->nocturno_inicio,
            nocturnoFin: $modelo->nocturno_fin,
            smmlv: $modelo->smmlv,
            auxilioTransporte: $modelo->auxilio_transporte,
            pctRn: (string) $modelo->pct_rn,
            pctRfd: (string) $modelo->pct_rfd,
            pctRfn: (string) $modelo->pct_rfn,
            pctHed: (string) $modelo->pct_hed,
            pctHen: (string) $modelo->pct_hen,
            pctHefd: (string) $modelo->pct_hefd,
            pctHefn: (string) $modelo->pct_hefn,
            pctSalud: (string) $modelo->pct_salud,
            pctPension: (string) $modelo->pct_pension,
            ibcPisoSmmlv: (string) $modelo->ibc_piso_smmlv,
            ibcTopeSmmlv: (string) $modelo->ibc_tope_smmlv,
            tvfConstitutivoSalario: $modelo->tvf_constitutivo_salario,
            redondeoModo: $modelo->redondeo_modo,
        );
    }

    /**
     * @return array<string, string>
     */
    private function festivos(int $anio, int $mes): array
    {
        $siguiente = $mes === 12
            ? ['anio' => $anio + 1]
            : ['anio' => $anio];

        return Festivo::query()
            ->whereIn('anio', [$anio, $siguiente['anio']])
            ->get()
            ->mapWithKeys(static fn (Festivo $festivo): array => [$festivo->fecha->toDateString() => $festivo->nombre])
            ->all();
    }

    /**
     * @return list<TurnoNomina>
     */
    private function turnos(int $empleadoId, CarbonImmutable $inicio, CarbonImmutable $fin): array
    {
        return Turno::query()
            ->where('empleado_id', $empleadoId)
            ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->orderBy('fecha')
            ->orderBy('orden')
            ->get()
            ->map(static fn (Turno $turno): TurnoNomina => new TurnoNomina(
                fecha: $turno->fecha->toDateString(),
                entrada: substr((string) $turno->entrada, 0, 5),
                salida: substr((string) $turno->salida, 0, 5),
                orden: $turno->orden,
            ))
            ->all();
    }

    /**
     * @return list<NovedadNomina>
     */
    private function novedades(int $empleadoId, CarbonImmutable $inicio, CarbonImmutable $fin): array
    {
        return Novedad::query()
            ->with('tipoNovedad')
            ->where('empleado_id', $empleadoId)
            ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->orderBy('fecha')
            ->get()
            ->map(static fn (Novedad $novedad): NovedadNomina => new NovedadNomina(
                fecha: $novedad->fecha->toDateString(),
                tipoCodigo: $novedad->tipoNovedad->codigo,
                descuentaAuxilio: $novedad->descuenta_auxilio,
                afectaSalario: $novedad->afecta_salario,
                afectaBaseHoras: $novedad->afecta_base_horas,
            ))
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function tvf(int $empleadoId, int $anio, int $mes): array
    {
        return TvfQuincena::query()
            ->where('empleado_id', $empleadoId)
            ->where('anio', $anio)
            ->where('mes', $mes)
            ->get()
            ->mapWithKeys(static fn (TvfQuincena $tvf): array => [$tvf->quincena => $tvf->valor])
            ->all();
    }

    /**
     * Salario que rige en algún momento del periodo.
     *
     * Un ingreso a mitad de mes (o un cambio de salario) deja días sin salario
     * vigente al inicio del periodo. Antes se rechazaba al empleado completo;
     * ahora se toma el salario más reciente que cubra el periodo y se prorratean
     * los días no cubiertos.
     */
    private function salarioDelPeriodo(Empleado $empleado, CarbonImmutable $inicio, CarbonImmutable $fin): ?EmpleadoSalario
    {
        return EmpleadoSalario::query()
            ->where('empleado_id', $empleado->id)
            ->whereDate('vigente_desde', '<=', $fin->toDateString())
            ->where(function ($query) use ($inicio): void {
                $query->whereNull('vigente_hasta')
                    ->orWhereDate('vigente_hasta', '>=', $inicio->toDateString());
            })
            ->orderByDesc('vigente_desde')
            ->first();
    }

    /**
     * Días del periodo anteriores a la vigencia del salario.
     *
     * Se excluyen del salario base de la quincena correspondiente y se informan
     * al usuario como advertencia.
     *
     * @return list<string>
     */
    private function fechasSinSalario(EmpleadoSalario $salario, CarbonImmutable $inicio, CarbonImmutable $fin): array
    {
        $desde = CarbonImmutable::parse($salario->vigente_desde->toDateString(), 'America/Bogota');

        if ($desde->lessThanOrEqualTo($inicio)) {
            return [];
        }

        $fechas = [];
        $cursor = $inicio->copy();

        while ($cursor->lessThan($desde) && $cursor->lessThanOrEqualTo($fin)) {
            $fechas[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        return $fechas;
    }
}
