<?php

namespace App\Http\Controllers\Nomina;

use App\Exports\NominaTurnosImportTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\ImportarTurnosNominaRequest;
use App\Http\Requests\Nomina\StoreTurnoNominaRequest;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\Festivo;
use App\Models\Nomina\Novedad;
use App\Models\Nomina\ProgramacionTurno;
use App\Models\Nomina\TipoNovedad;
use App\Models\Nomina\Turno;
use App\Models\Nomina\TurnoProgramacion;
use App\Services\Nomina\Dto\TurnoNomina;
use App\Services\Nomina\ImportadorTurnosNomina;
use App\Services\Nomina\NominaAuditService;
use App\Services\Nomina\NominaVisibility;
use App\Services\Nomina\ProgramacionTurnoService;
use App\Services\Nomina\SerieTurnoService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TurnoNominaController extends Controller
{
    /**
     * Programación mensual: una fila por empleado activo y una columna por día.
     *
     * La vista muestra el mes completo de un vistazo (cédula, nombre, turnos y
     * total de horas); el detalle de cada día se edita en un modal.
     */
    public function index(Request $request, SerieTurnoService $series, ProgramacionTurnoService $programacionService): View
    {
        // Tras un error de validación del modal, el periodo vuelve al mes del día editado.
        $fechaError = (string) $request->session()->getOldInput('fecha', '');
        $anioError = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaError) === 1 ? (int) substr($fechaError, 0, 4) : null;
        $mesError = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaError) === 1 ? (int) substr($fechaError, 5, 2) : null;

        $anio = (int) $request->integer('anio', $anioError ?? (int) now()->year);
        $anio = $anio >= 2020 && $anio <= 2100 ? $anio : (int) now()->year;

        $mes = (int) $request->integer('mes', $mesError ?? (int) now()->month);
        $mes = $mes >= 1 && $mes <= 12 ? $mes : (int) now()->month;

        $inicio = CarbonImmutable::create($anio, $mes, 1, 0, 0, 0, 'America/Bogota');
        $fin = $inicio->endOfMonth();

        // Festivos del mes: se resaltan para ubicar la programación de un vistazo.
        $festivos = Festivo::query()
            ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->get()
            ->mapWithKeys(fn (Festivo $festivo): array => [
                $festivo->fecha->toDateString() => (string) ($festivo->nombre ?: 'Festivo'),
            ]);

        $dias = [];

        for ($indice = 0; $indice < $inicio->daysInMonth; $indice++) {
            $fecha = $inicio->addDays($indice);
            $iso = $fecha->toDateString();

            $dias[] = [
                'fecha' => $iso,
                'numero' => $fecha->day,
                'abrev' => mb_strtoupper($fecha->locale('es')->isoFormat('dd'), 'UTF-8'),
                'domingo' => $fecha->isSunday(),
                'festivo' => $festivos[$iso] ?? null,
            ];
        }

        // Empleados programados del mes: lista curada de personas que ya existe
        // en el catálogo. Agregar o quitar a alguien aquí no borra sus turnos.
        // El selector superior filtra por programación con nombre; «Todas» muestra
        // el mes completo (incluye filas heredadas sin programación asignada).
        $listaProgramaciones = NominaVisibility::forUser($request->user())
            ->programaciones(ProgramacionTurno::query())
            ->periodo($anio, $mes)
            ->withCount('empleados')
            ->orderBy('nombre')
            ->get();

        $programacionId = $request->has('programacion_id')
            ? (int) $request->integer('programacion_id')
            : (int) ($listaProgramaciones->first()->id ?? 0);

        $programacionActiva = $programacionId > 0
            ? $listaProgramaciones->firstWhere('id', $programacionId)
            : null;

        if ($programacionId > 0 && ! $programacionActiva) {
            $programacionId = 0;
        }

        $visibilidad = NominaVisibility::forUser($request->user());

        $programadosQuery = $visibilidad
            ->porEmpleado(TurnoProgramacion::query())
            ->periodo($anio, $mes);

        if ($programacionId > 0) {
            $programadosQuery->where('programacion_id', $programacionId);
        }

        $programados = $programadosQuery
            ->orderBy('orden')
            ->orderBy('id')
            ->pluck('empleado_id')
            ->all();

        $idsVisibles = array_values(array_unique($programados));

        // Posición manual de cada empleado programado en el mes.
        $posicion = array_flip($programados);

        $empleados = $visibilidad->empleados(Empleado::query())
            ->whereIn('id', $idsVisibles)
            ->with('fichaProfile:id,position_name,phone')
            ->get()
            // Se respeta el orden de la programación; lo demás al final por nombre.
            ->sortBy(fn (Empleado $empleado): string => sprintf(
                '%04d-%s',
                $posicion[$empleado->id] ?? 9999,
                $empleado->nombre,
            ))
            ->values();

        // Catálogo del modal «Programar empleados»: activos aún no programados
        // y siempre dentro del área del usuario.
        $disponibles = $visibilidad->empleados(Empleado::query())
            ->where('activo', true)
            ->whereNotIn('id', $idsVisibles)
            ->orderBy('nombre')
            ->get(['id', 'cedula', 'nombre'])
            ->map(fn (Empleado $empleado): array => [
                'id' => $empleado->id,
                'cedula' => (string) $empleado->cedula,
                'nombre' => (string) $empleado->nombre,
            ])
            ->all();

        $turnos = Turno::query()
            ->whereIn('empleado_id', $empleados->pluck('id'))
            ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->orderBy('orden')
            ->get()
            ->groupBy('empleado_id');

        // Novedades del mes por empleado y fecha: se muestran como chip en la
        // celda y alimentan la sección de novedad del modal del día.
        $novedadesMes = Novedad::query()
            ->with(['tipoNovedad:id,nombre,codigo,descuenta_auxilio,afecta_salario,afecta_base_horas,activo'])
            ->whereIn('empleado_id', $empleados->pluck('id'))
            ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->orderBy('fecha')
            ->get();

        $novedadesPayload = [];

        foreach ($novedadesMes as $novedad) {
            $novedadesPayload[(string) $novedad->empleado_id][$novedad->fecha->toDateString()][] = [
                'id' => $novedad->id,
                'tipo_id' => (int) $novedad->tipo_novedad_id,
                'tipo' => (string) ($novedad->tipoNovedad?->nombre ?? ''),
                'notas' => (string) ($novedad->notas ?? ''),
                'descuenta_auxilio' => (bool) $novedad->descuenta_auxilio,
                'afecta_salario' => (bool) $novedad->afecta_salario,
                'afecta_base_horas' => (bool) $novedad->afecta_base_horas,
            ];
        }

        // Catálogo de tipos activos para el registro de novedades del día.
        $tiposNovedad = TipoNovedad::query()->activo()->orderBy('orden')->orderBy('nombre')->get();

        // Empleados activos del área para registrar novedades (no solo los programados).
        $empleadosNovedad = $visibilidad->empleados(Empleado::query())
            ->where('activo', true)
            ->orderBy('nombre')
            ->get(['id', 'cedula', 'nombre']);
        $tiposNovedadPayload = $tiposNovedad
            ->map(fn (TipoNovedad $tipo): array => [
                'id' => $tipo->id,
                'nombre' => (string) $tipo->nombre,
                'descuenta_auxilio' => (bool) $tipo->descuenta_auxilio,
                'afecta_salario' => (bool) $tipo->afecta_salario,
                'afecta_base_horas' => (bool) $tipo->afecta_base_horas,
            ])
            ->values()
            ->all();

        $filas = [];
        $empleadosPayload = [];
        $turnosPayload = [];
        $minutosTotales = 0;
        $conProgramacion = 0;

        foreach ($empleados as $empleado) {
            $claveEmpleado = (string) $empleado->id;

            /** @var Collection<string, Collection<int, Turno>> $porFecha */
            $porFecha = ($turnos[$empleado->id] ?? collect())
                ->groupBy(fn (Turno $turno): string => $turno->fecha->toDateString());

            // Novedades del empleado indexadas por fecha (chip compacto en la celda).
            $novedadesEmpleado = $novedadesMes
                ->where('empleado_id', $empleado->id)
                ->groupBy(fn (Novedad $novedad): string => $novedad->fecha->toDateString())
                ->map(fn (Collection $lista): array => $lista
                    ->map(fn (Novedad $novedad): array => [
                        'id' => $novedad->id,
                        'tipo' => (string) ($novedad->tipoNovedad?->nombre ?? ''),
                        'codigo' => (string) ($novedad->tipoNovedad?->codigo ?? ''),
                    ])
                    ->values()
                    ->all())
                ->all();

            $celdas = [];
            $minutosEmpleado = 0;
            $payloadEmpleado = [];

            foreach ($dias as $dia) {
                $lista = $porFecha[$dia['fecha']] ?? collect();
                $novedadesDia = $novedadesEmpleado[$dia['fecha']] ?? [];

                // Un día sin turnos ni novedades no se dibuja.
                if ($lista->isEmpty() && $novedadesDia === []) {
                    continue;
                }

                $chips = [];

                foreach ($lista as $turno) {
                    $dto = new TurnoNomina(
                        $dia['fecha'],
                        (string) $turno->entrada,
                        (string) $turno->salida,
                        (int) $turno->orden,
                    );

                    $duracion = $dto->duracionMinutos();
                    $minutosEmpleado += $duracion;

                    $entrada = substr((string) $turno->entrada, 0, 5);
                    $salida = substr((string) $turno->salida, 0, 5);

                    $chips[] = [
                        'entrada' => $entrada,
                        'salida' => $salida,
                        // Horas compactas para la celda («06–14» / «06:30–15»).
                        'corta_entrada' => self::horaCorta($entrada),
                        'corta_salida' => self::horaCorta($salida),
                        // Turno nocturno: cruza medianoche o inicia de noche.
                        'noche' => $dto->cruzaMedianoche() || (int) substr($entrada, 0, 2) >= 19,
                        'horas' => self::duracionCorta($duracion),
                        'notas' => (string) ($turno->notas ?? ''),
                    ];

                    $payloadEmpleado[$dia['fecha']][] = [
                        'entrada' => $entrada,
                        'salida' => $salida,
                        'notas' => (string) ($turno->notas ?? ''),
                    ];
                }

                $celdas[$dia['fecha']] = $chips;
            }

            $minutosTotales += $minutosEmpleado;

            if ($payloadEmpleado !== []) {
                $conProgramacion++;
            }

            $filas[] = [
                'id' => $empleado->id,
                'nombre' => (string) $empleado->nombre,
                'cedula' => (string) $empleado->cedula,
                'cargo' => (string) ($empleado->fichaProfile?->position_name ?? ''),
                'telefono' => (string) ($empleado->fichaProfile?->phone ?? ''),
                'celdas' => $celdas,
                // Novedades por fecha: se pintan como chip en la celda y en el modal.
                'novedades' => $novedadesEmpleado,
                'minutos' => $minutosEmpleado,
                'horas' => number_format($minutosEmpleado / 60, 2, ',', '.'),
                'horas_titulo' => self::formatearDuracion($minutosEmpleado),
                'con_turnos' => $payloadEmpleado !== [],
            ];

            $empleadosPayload[] = [
                'id' => $empleado->id,
                'cedula' => (string) $empleado->cedula,
                'nombre' => (string) $empleado->nombre,
            ];

            $turnosPayload[$claveEmpleado] = $payloadEmpleado;
        }

        // Si la validación del modal falló, se reabre con los datos enviados.
        $prefill = null;

        if ($request->session()->hasOldInput('fecha') && $request->session()->hasOldInput('empleado_id')) {
            $prefill = [
                'empleadoId' => (string) $request->session()->getOldInput('empleado_id'),
                'fecha' => (string) $request->session()->getOldInput('fecha'),
                'prefill' => [
                    'entrada1' => (string) $request->session()->getOldInput('entrada1', ''),
                    'salida1' => (string) $request->session()->getOldInput('salida1', ''),
                    'entrada2' => (string) $request->session()->getOldInput('entrada2', ''),
                    'salida2' => (string) $request->session()->getOldInput('salida2', ''),
                    'notas' => (string) $request->session()->getOldInput('notas', ''),
                ],
            ];
        }

        $puedeGestionarSeries = $request->user()?->can('nomina.parametros') ?? false;
        $puedeAplicarSeries = $request->user()?->can('nomina.calcular') ?? false;
        $seriesPayload = ($puedeGestionarSeries || $puedeAplicarSeries) ? $series->listar() : [];

        // Opciones del selector superior: «Todas» + programaciones del periodo.
        $programacionesOpciones = ['' => 'Todas las programaciones'];

        foreach ($listaProgramaciones as $programacion) {
            $programacionesOpciones[(string) $programacion->id] = sprintf(
                '%s · %d empleado(s)',
                $programacion->nombre,
                (int) ($programacion->empleados_count ?? 0),
            );
        }

        // Si falló la validación de una programación, se reabre su modal.
        $formularioProgramacion = (string) $request->session()->getOldInput('formulario', '');
        $abrirFormularioProgramacion = in_array($formularioProgramacion, ['crear', 'editar'], true)
            ? $formularioProgramacion
            : null;

        return view('modules.nomina.turnos.index', [
            'filas' => $filas,
            'dias' => $dias,
            'anio' => $anio,
            'mes' => $mes,
            // Programaciones con nombre del periodo y la activa en la grilla.
            'programaciones' => $listaProgramaciones,
            'programacionesOpciones' => $programacionesOpciones,
            'programacionId' => $programacionId,
            'programacionActiva' => $programacionActiva,
            'abrirFormularioProgramacion' => $abrirFormularioProgramacion,
            // Catálogos del modal: horas 00–23 y minutos 00–59 en formato militar.
            'horasOpciones' => self::opcionesNumericas(24),
            'minutosOpciones' => self::opcionesNumericas(60),
            'mesNombre' => ucfirst($inicio->locale('es')->monthName),
            // Sin área asignada la grilla llega vacía y la vista lo explica.
            'sinArea' => ! $visibilidad->tieneAlcance(),
            'puedeEditar' => $request->user()?->can('nomina.calcular') ?? false,
            // Programar o quitar empleados del mes usa el mismo permiso que capturar turnos.
            'puedeProgramar' => $request->user()?->can('nomina.calcular') ?? false,
            // Series: administrar es configuración; aplicarlas es captura de turnos.
            'puedeGestionarSeries' => $puedeGestionarSeries,
            'puedeAplicarSeries' => $puedeAplicarSeries,
            'series' => $seriesPayload,
            // Catálogo del modal: empleados activos que aún no están en el mes.
            'disponibles' => $disponibles,
            // Tipos activos para registrar la novedad del día desde el modal.
            'tiposNovedad' => $tiposNovedad,
            'empleadosNovedad' => $empleadosNovedad,
            'resumen' => [
                'empleados' => count($filas),
                'programados' => $conProgramacion,
                'horas' => number_format($minutosTotales / 60, 2, ',', '.'),
                'novedades' => $novedadesMes->count(),
            ],
            'payload' => [
                'anio' => $anio,
                'mes' => $mes,
                'mesNombre' => ucfirst($inicio->locale('es')->monthName),
                'empleados' => $empleadosPayload,
                'turnos' => $turnosPayload,
                // Novedades por empleado y fecha: chip de la celda y sección del modal.
                'novedades' => $novedadesPayload,
                'tiposNovedad' => $tiposNovedadPayload,
                'novedadDeleteUrl' => route('nomina.novedades.destroy', ['novedad' => '__NOVEDAD__']),
                // Catálogo completo de activos del área para la novedad por rango.
                'empleadosNovedad' => $empleadosNovedad
                    ->map(fn (Empleado $empleado): array => [
                        'id' => $empleado->id,
                        'cedula' => (string) $empleado->cedula,
                        'nombre' => (string) $empleado->nombre,
                    ])
                    ->values()
                    ->all(),
                'dias' => $dias,
                'abrir' => $prefill,
                'disponibles' => $disponibles,
                'series' => $seriesPayload,
                'puedeGestionarSeries' => $puedeGestionarSeries,
                'puedeAplicarSeries' => $puedeAplicarSeries,
                'programacionId' => $programacionId,
                'abrirFormularioProgramacion' => $abrirFormularioProgramacion,
                'serieStoreUrl' => route('nomina.series.store'),
                'serieUpdateUrl' => route('nomina.series.update', ['serie' => '__SERIE__']),
                'serieDeleteUrl' => route('nomina.series.destroy', ['serie' => '__SERIE__']),
                'seriePreviewUrl' => route('nomina.series.preview', ['serie' => '__SERIE__']),
                'serieAplicarUrl' => route('nomina.series.aplicar', ['serie' => '__SERIE__']),
            ],
        ]);
    }

    public function store(
        StoreTurnoNominaRequest $request,
        NominaAuditService $audit,
        ProgramacionTurnoService $programacionService,
    ): RedirectResponse {
        $datos = $request->validated();

        // Solo se capturan turnos de empleados del área del usuario.
        $this->asegurarEmpleadoEnAlcance($request, (int) $datos['empleado_id']);

        $creados = DB::transaction(function () use ($datos, $request): int {
            Turno::query()
                ->where('empleado_id', $datos['empleado_id'])
                ->whereDate('fecha', $datos['fecha'])
                ->delete();

            $creados = 0;

            foreach ([1 => ['entrada1', 'salida1'], 2 => ['entrada2', 'salida2']] as $orden => $campos) {
                $entrada = (string) ($datos[$campos[0]] ?? '');
                $salida = (string) ($datos[$campos[1]] ?? '');

                if ($entrada === '' || $salida === '') {
                    continue;
                }

                Turno::query()->create([
                    'empleado_id' => $datos['empleado_id'],
                    'fecha' => $datos['fecha'],
                    'orden' => $orden,
                    'entrada' => $entrada,
                    'salida' => $salida,
                    'notas' => $datos['notas'] ?? null,
                    'created_by' => $request->user()?->id,
                    'updated_by' => $request->user()?->id,
                ]);

                $creados++;
            }

            return $creados;
        });

        // Guardar un turno implica que la persona está programada en ese mes.
        $this->asegurarProgramacion(
            (int) $datos['empleado_id'],
            (int) substr((string) $datos['fecha'], 0, 4),
            (int) substr((string) $datos['fecha'], 5, 2),
            $request->user()?->id,
            filled($datos['programacion_id'] ?? null) ? (int) $datos['programacion_id'] : null,
            $programacionService,
            NominaVisibility::forUser($request->user())->areaKey(),
        );

        $audit->registro('turnos', 'guardar', [
            'empleado_id' => (int) $datos['empleado_id'],
            'fecha' => $datos['fecha'],
            'turnos' => $creados,
        ], $request->user()?->id);

        $destino = array_filter([
            'anio' => (int) substr((string) $datos['fecha'], 0, 4),
            'mes' => (int) substr((string) $datos['fecha'], 5, 2),
            'programacion_id' => filled($datos['programacion_id'] ?? null) ? (int) $datos['programacion_id'] : null,
        ], static fn (mixed $valor): bool => $valor !== null);

        return redirect()
            ->route('nomina.turnos.index', $destino)
            ->with('success', 'Turno(s) guardado(s) para la fecha.');
    }

    public function destroy(Request $request, Turno $turno, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.calcular'), 403);

        // Un turno de otra área no se puede borrar desde esta sesión.
        $this->asegurarEmpleadoEnAlcance($request, (int) $turno->empleado_id);

        $empleadoId = $turno->empleado_id;
        $fecha = $turno->fecha;

        $turno->delete();

        $audit->registro('turnos', 'eliminar', [
            'empleado_id' => $empleadoId,
            'fecha' => $fecha->toDateString(),
            'turno_id' => $turno->id,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.turnos.index', [
                'empleado_id' => $empleadoId,
                'anio' => $fecha->year,
                'mes' => $fecha->month,
            ])
            ->with('success', 'Turno eliminado.');
    }

    /**
     * Vacía los turnos de un empleado en una fecha (acción del modal).
     */
    public function vaciarDia(Request $request, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.calcular'), 403);

        $datos = $request->validate([
            'empleado_id' => ['required', 'integer'],
            'fecha' => ['required', 'date'],
        ]);

        // Vaciar el día afecta a un empleado: debe ser del área del usuario.
        $this->asegurarEmpleadoEnAlcance($request, (int) $datos['empleado_id']);

        $eliminados = Turno::query()
            ->where('empleado_id', (int) $datos['empleado_id'])
            ->whereDate('fecha', $datos['fecha'])
            ->delete();

        $audit->registro('turnos', 'vaciar_dia', [
            'empleado_id' => (int) $datos['empleado_id'],
            'fecha' => $datos['fecha'],
            'turnos' => $eliminados,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.turnos.index', [
                'anio' => (int) substr((string) $datos['fecha'], 0, 4),
                'mes' => (int) substr((string) $datos['fecha'], 5, 2),
            ])
            ->with('success', 'Se vació la programación del día.');
    }

    /**
     * Elimina los turnos de varios días seleccionados en la grilla.
     *
     * Cada clave recibida tiene la forma `empleado_id|YYYY-MM-DD` y borra todos
     * los turnos de ese empleado en esa fecha (selección por día completo).
     */
    public function destroySeleccion(Request $request, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.calcular'), 403);

        $datos = $request->validate([
            'dias' => ['required', 'array', 'min:1', 'max:500'],
            'dias.*' => ['string', 'regex:/^\d+\|\d{4}-\d{2}-\d{2}$/'],
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
        ], [
            'dias.required' => 'Seleccione al menos un día para eliminar sus turnos.',
            'dias.min' => 'Seleccione al menos un día para eliminar sus turnos.',
        ]);

        $pares = collect($datos['dias'])
            ->map(static fn (string $clave): array => explode('|', $clave, 2))
            ->map(static fn (array $par): array => [
                'empleado_id' => (int) $par[0],
                'fecha' => $par[1],
            ])
            ->unique(static fn (array $par): string => $par['empleado_id'].'|'.$par['fecha'])
            ->values();

        // Toda la selección debe pertenecer al área del usuario antes de borrar.
        $this->asegurarEmpleadosEnAlcance($request, $pares->pluck('empleado_id')->all());

        $eliminados = DB::transaction(function () use ($pares): int {
            $total = 0;

            foreach ($pares as $par) {
                $total += Turno::query()
                    ->where('empleado_id', $par['empleado_id'])
                    ->whereDate('fecha', $par['fecha'])
                    ->delete();
            }

            return $total;
        });

        $audit->registro('turnos', 'eliminar_seleccion', [
            'empleado_ids' => $pares->pluck('empleado_id')->unique()->values()->all(),
            'fechas' => $pares->pluck('fecha')->unique()->values()->all(),
            'dias' => $pares->count(),
            'turnos' => $eliminados,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.turnos.index', [
                'anio' => (int) $datos['anio'],
                'mes' => (int) $datos['mes'],
            ])
            ->with('success', sprintf(
                'Se eliminaron %d turno(s) de %d día(s) seleccionado(s).',
                $eliminados,
                $pares->count(),
            ));
    }

    /**
     * Agrega empleados existentes a la programación del mes.
     *
     * No crea empleados: solo incorpora al periodo personas que ya están en el
     * catálogo del módulo.
     */
    public function programar(
        Request $request,
        NominaAuditService $audit,
        ProgramacionTurnoService $programacionService,
    ): RedirectResponse {
        abort_unless($request->user()?->can('nomina.calcular'), 403);

        $datos = $request->validate([
            'empleado_ids' => ['required', 'array', 'min:1'],
            'empleado_ids.*' => ['integer', 'exists:nomina_empleados,id'],
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
            'programacion_id' => ['nullable', 'integer', 'exists:nomina_programaciones,id'],
        ], [
            'empleado_ids.required' => 'Seleccione al menos un empleado para programar.',
        ]);

        $anio = (int) $datos['anio'];
        $mes = (int) $datos['mes'];
        $desdeProgramacion = filled($datos['programacion_id'] ?? null);

        // Nadie programa empleados de otra área en su grilla.
        $this->asegurarEmpleadosEnAlcance($request, array_map('intval', $datos['empleado_ids']));

        if ($desdeProgramacion) {
            $programacion = NominaVisibility::forUser($request->user())
                ->programaciones(ProgramacionTurno::query())
                ->findOrFail((int) $datos['programacion_id']);

            if ($programacion->anio !== $anio || $programacion->mes !== $mes) {
                return back()
                    ->withInput()
                    ->withErrors(['programacion_id' => 'La programación no pertenece al periodo seleccionado.']);
            }
        } else {
            $programacion = $programacionService->asegurarGeneral(
                $anio,
                $mes,
                $request->user()?->id,
                NominaVisibility::forUser($request->user())->areaKey(),
            );
        }

        $agregados = 0;

        DB::transaction(function () use ($datos, $programacion, $request, $programacionService, &$agregados): void {
            foreach (array_unique($datos['empleado_ids']) as $empleadoId) {
                $estado = $programacionService->incluirEmpleado(
                    (int) $empleadoId,
                    $programacion,
                    $request->user()?->id,
                );

                if ($estado !== 'sin_cambios') {
                    $agregados++;
                }
            }
        });

        $audit->registro('turnos', 'programar', [
            'anio' => $anio,
            'mes' => $mes,
            'programacion_id' => $programacion->id,
            'programacion' => $programacion->nombre,
            'empleados' => $agregados,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.turnos.index', array_filter([
                'anio' => $anio,
                'mes' => $mes,
                'programacion_id' => $desdeProgramacion ? $programacion->id : null,
            ], static fn (mixed $valor): bool => $valor !== null))
            ->with('success', $agregados === 1
                ? "Empleado agregado a la programación «{$programacion->nombre}»."
                : "Se agregaron {$agregados} empleados a la programación «{$programacion->nombre}».");
    }

    /**
     * Quita un empleado de la programación del mes.
     *
     * Solo lo saca de la grilla: sus turnos guardados se conservan.
     */
    public function quitar(Request $request, Empleado $empleado, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.calcular'), 403);

        $this->asegurarEmpleadoEnAlcance($request, (int) $empleado->id);

        $datos = $request->validate([
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $anio = (int) $datos['anio'];
        $mes = (int) $datos['mes'];

        TurnoProgramacion::query()
            ->periodo($anio, $mes)
            ->where('empleado_id', $empleado->id)
            ->delete();

        $audit->registro('turnos', 'quitar_empleado', [
            'empleado_id' => $empleado->id,
            'cedula' => $empleado->cedula,
            'anio' => $anio,
            'mes' => $mes,
        ], $request->user()?->id);

        $destino = array_filter([
            'anio' => $anio,
            'mes' => $mes,
            'programacion_id' => (int) $request->integer('programacion_id') ?: null,
        ], static fn (mixed $valor): bool => $valor !== null);

        return redirect()
            ->route('nomina.turnos.index', $destino)
            ->with('success', 'Empleado retirado de la programación del mes.');
    }

    public function plantilla(): StreamedResponse
    {
        return (new NominaTurnosImportTemplateExport)->download();
    }

    public function importar(
        ImportarTurnosNominaRequest $request,
        ImportadorTurnosNomina $importador,
        NominaAuditService $audit,
        ProgramacionTurnoService $programacionService,
    ): RedirectResponse {
        $archivo = $request->file('archivo');
        $stats = $importador->importar(
            $archivo->getRealPath(),
            $request->user()?->id,
            $archivo->getClientOriginalExtension(),
            // La importación respeta el área del usuario.
            NominaVisibility::forUser($request->user()),
        );

        $audit->registro('turnos', 'importar', [
            'dias' => $stats['dias'],
            'turnos' => $stats['turnos'],
            'skipped' => $stats['skipped'],
            'duplicates' => $stats['duplicates'],
            'archivo' => $archivo->getClientOriginalName(),
        ], $request->user()?->id);

        $mensaje = sprintf(
            'Se importaron %d día(s) y %d turno(s).',
            $stats['dias'],
            $stats['turnos'],
        );

        if ($stats['duplicates'] > 0) {
            $mensaje .= sprintf(' %d fila(s) duplicada(s): se conservó la última.', $stats['duplicates']);
        }

        if ($stats['empty_rows'] > 0) {
            $mensaje .= sprintf(' %d fila(s) vacía(s) ignorada(s).', $stats['empty_rows']);
        }

        if ($stats['skipped'] > 0) {
            $mensaje .= sprintf(' %d fila(s) con error.', $stats['skipped']);
        }

        // La importación también incorpora a la programación del periodo visible
        // a quienes queden con turnos en ese mes.
        $anioImportado = (int) $request->integer('anio');
        $mesImportado = (int) $request->integer('mes');
        $programacionImportada = (int) $request->integer('programacion_id') ?: null;

        if ($anioImportado > 0 && $mesImportado > 0) {
            $inicioMes = CarbonImmutable::create($anioImportado, $mesImportado, 1);
            // Solo los turnos de empleados del área del usuario.
            $empleadosImportados = NominaVisibility::forUser($request->user())
                ->porEmpleado(Turno::query())
                ->whereBetween('fecha', [$inicioMes->toDateString(), $inicioMes->endOfMonth()->toDateString()])
                ->distinct()
                ->pluck('empleado_id');

            foreach ($empleadosImportados as $empleadoImportado) {
                $this->asegurarProgramacion(
                    (int) $empleadoImportado,
                    $anioImportado,
                    $mesImportado,
                    $request->user()?->id,
                    $programacionImportada,
                    $programacionService,
                    NominaVisibility::forUser($request->user())->areaKey(),
                );
            }
        }

        return redirect()
            ->route('nomina.turnos.index', array_filter([
                'empleado_id' => (int) $request->integer('empleado_id') ?: null,
                'anio' => (int) $request->integer('anio') ?: null,
                'mes' => (int) $request->integer('mes') ?: null,
                'programacion_id' => $programacionImportada,
            ], static fn (mixed $valor): bool => $valor !== null))
            ->with('success', $mensaje)
            ->with('import_done', true)
            ->with('status', $mensaje)
            ->with('import_failures', array_map(
                static fn (array $failure): array => [
                    'row' => $failure['fila'],
                    'identifier' => '',
                    'reason' => $failure['mensaje'],
                ],
                array_slice($stats['failures'], 0, 50),
            ));
    }

    /**
     * Garantiza que el empleado quede incluido en la programación del mes.
     *
     * Se llama al guardar turnos para que la grilla del periodo no oculte a
     * quien tenga programación capturada aunque no se haya agregado a mano.
     */
    private function asegurarProgramacion(
        int $empleadoId,
        int $anio,
        int $mes,
        ?int $userId,
        ?int $programacionId,
        ProgramacionTurnoService $programacionService,
        ?string $areaKey = null,
    ): void {
        $programacion = $programacionId !== null
            ? ProgramacionTurno::query()->find($programacionId)
            : null;

        if (! $programacion instanceof ProgramacionTurno
            || $programacion->anio !== $anio
            || $programacion->mes !== $mes) {
            // La GENERAL es por área: cada área mantiene la suya del mes.
            $programacion = $programacionService->asegurarGeneral($anio, $mes, $userId, $areaKey);
        }

        $registro = TurnoProgramacion::query()->firstOrNew([
            'empleado_id' => $empleadoId,
            'anio' => $anio,
            'mes' => $mes,
        ]);

        if (! $registro->exists) {
            $registro->orden = (int) TurnoProgramacion::query()
                ->periodo($anio, $mes)
                ->max('orden') + 1;
            $registro->created_by = $userId;
            $registro->programacion_id = $programacion->id;
            $registro->save();

            return;
        }

        // Solo completa filas heredadas sin programación; no mueve de grupo.
        if ($registro->programacion_id === null) {
            $registro->update(['programacion_id' => $programacion->id]);
        }
    }

    /**
     * Aborta si el empleado no pertenece al área del usuario.
     *
     * Regla única de escritura del módulo: nadie captura turnos, novedades ni
     * programaciones de empleados de otra área.
     */
    private function asegurarEmpleadoEnAlcance(Request $request, int $empleadoId): void
    {
        $empleado = Empleado::query()->find($empleadoId);

        abort_unless(
            $empleado instanceof Empleado
                && NominaVisibility::forUser($request->user())->puedeOperarEmpleado($empleado),
            403,
            'El empleado no pertenece a su área.',
        );
    }

    /**
     * Verifica en bloque que todos los empleados estén dentro del alcance.
     *
     * @param  list<int|string>  $empleadoIds
     */
    private function asegurarEmpleadosEnAlcance(Request $request, array $empleadoIds): void
    {
        $visibilidad = NominaVisibility::forUser($request->user());

        if ($visibilidad->sinRestriccion()) {
            return;
        }

        $ids = array_values(array_unique(array_map('intval', $empleadoIds)));

        if ($ids === []) {
            abort(403, 'No hay empleados seleccionados.');
        }

        $ajenos = $visibilidad->empleados(Empleado::query())
            ->whereIn('id', $ids)
            ->count();

        abort_unless(
            $ajenos === count($ids),
            403,
            'La selección incluye empleados de otra área.',
        );
    }

    /**
     * Catálogo de valores de dos dígitos para los selectores de hora/minuto.
     *
     * @return array<string, string>
     */
    private static function opcionesNumericas(int $cantidad): array
    {
        $opciones = [];

        for ($indice = 0; $indice < $cantidad; $indice++) {
            $valor = str_pad((string) $indice, 2, '0', STR_PAD_LEFT);
            $opciones[$valor] = $valor;
        }

        return $opciones;
    }

    /**
     * Hora compacta para las celdas del calendario («6», «6:30», «0:30»).
     */
    private static function horaCorta(string $hora): string
    {
        $hora = substr($hora, 0, 5);
        $horaEntera = (int) substr($hora, 0, 2);
        $minutos = substr($hora, 3, 2);

        return $minutos === '00'
            ? (string) $horaEntera
            : $horaEntera.':'.$minutos;
    }

    /**
     * Duración en formato corto para la celda del calendario («8h», «7.5h»).
     */
    private static function duracionCorta(int $minutos): string
    {
        if ($minutos <= 0) {
            return '—';
        }

        $horas = $minutos / 60;

        return rtrim(rtrim(number_format($horas, 1, '.', ''), '0'), '.').'h';
    }

    /**
     * Duración legible para el total del empleado («160 h 30 min»).
     */
    private static function formatearDuracion(int $minutos): string
    {
        if ($minutos <= 0) {
            return '0 h';
        }

        $horas = intdiv($minutos, 60);
        $resto = $minutos % 60;

        return $resto === 0
            ? sprintf('%d h', $horas)
            : sprintf('%d h %02d min', $horas, $resto);
    }
}
