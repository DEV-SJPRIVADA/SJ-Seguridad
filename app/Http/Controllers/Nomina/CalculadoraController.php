<?php

namespace App\Http\Controllers\Nomina;

use App\Enums\Nomina\ModoCalculo;
use App\Enums\Nomina\TipoUso;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\CalcularNominaRequest;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\ProgramacionTurno;
use App\Models\Nomina\TipoNovedad;
use App\Models\Nomina\TurnoProgramacion;
use App\Services\Access\NominaAccessService;
use App\Services\Nomina\Dto\ResultadoMes;
use App\Services\Nomina\LiquidadorNomina;
use App\Services\Nomina\NominaAuditService;
use App\Services\Nomina\NominaVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CalculadoraController extends Controller
{
    public function index(Request $request): View
    {
        return view('modules.nomina.calculadora.index', $this->datosVista($request));
    }

    public function calcular(
        CalcularNominaRequest $request,
        LiquidadorNomina $liquidador,
        NominaAuditService $audit,
    ): View|RedirectResponse {
        $datos = $request->validated();
        $user = $request->user();
        $acceso = app(NominaAccessService::class);
        $visibilidad = NominaVisibility::forUser($user);
        $esProgramacion = ($datos['tipo_liquidacion'] ?? 'empleado') === 'programacion';

        // Con liquidación por empleado, la persona debe ser del área del usuario.
        if (! $esProgramacion) {
            $empleado = $visibilidad->empleados(Empleado::query())->find((int) $datos['empleado_id']);
            abort_unless($empleado instanceof Empleado, 403, 'El empleado no pertenece a su área.');
        }

        // El área que valida se toma del usuario; un administrador puede elegirla.
        $areaKey = $visibilidad->sinRestriccion()
            ? ($datos['area_key'] ?? null)
            : $visibilidad->areaKey();

        if ($areaKey !== null && ! array_key_exists($areaKey, $acceso->allowedAreas($user))) {
            return back()
                ->withInput()
                ->withErrors(['area_key' => 'No puede registrar validaciones para esa área.']);
        }

        if ($esProgramacion) {
            return $this->calcularProgramacion($request, $liquidador, $audit, $datos, $areaKey);
        }

        try {
            $resultado = $liquidador->calcular(
                empleadoId: (int) $datos['empleado_id'],
                anio: (int) $datos['anio'],
                mes: (int) $datos['mes'],
                modo: ModoCalculo::from($datos['modo']),
                tipoUso: TipoUso::Validacion,
                areaKey: $areaKey,
                guardar: $request->boolean('guardar'),
                userId: $user?->id,
            );
        } catch (\RuntimeException $exception) {
            return back()
                ->withInput()
                ->withErrors(['calculo' => $exception->getMessage()]);
        }

        $audit->calcular('calcular', [
            'empleado_id' => (int) $datos['empleado_id'],
            'anio' => (int) $datos['anio'],
            'mes' => (int) $datos['mes'],
            'modo' => $datos['modo'],
            'guardar' => $request->boolean('guardar'),
            'neto_total' => $resultado->netoTotal,
        ], $user?->id);

        return view('modules.nomina.calculadora.index', $this->datosVista(
            $request,
            $resultado,
            [
                'tipo_liquidacion' => 'empleado',
                'programacion_id' => null,
                'empleado_id' => (int) $datos['empleado_id'],
                'anio' => (int) $datos['anio'],
                'mes' => (int) $datos['mes'],
                'modo' => $datos['modo'],
                'tvf_primera' => (int) ($datos['tvf_primera'] ?? 0),
                'tvf_segunda' => (int) ($datos['tvf_segunda'] ?? 0),
                'area_key' => $datos['area_key'] ?? null,
                'guardar' => $request->boolean('guardar'),
            ],
        ));
    }

    /**
     * Liquida en bloque a todos los empleados activos de una programación.
     *
     * Los empleados sin salario vigente o con parámetros faltantes se omiten:
     * se listan con su motivo y se guardan solo los cálculos exitosos.
     *
     * @param  array<string, mixed>  $datos
     */
    private function calcularProgramacion(
        CalcularNominaRequest $request,
        LiquidadorNomina $liquidador,
        NominaAuditService $audit,
        array $datos,
        ?string $areaKey,
    ): View|RedirectResponse {
        $anio = (int) $datos['anio'];
        $mes = (int) $datos['mes'];
        $guardar = $request->boolean('guardar');
        $modo = ModoCalculo::from($datos['modo']);

        // La programación debe estar en el alcance del usuario.
        $visibilidad = NominaVisibility::forUser($request->user());
        $programacion = $visibilidad
            ->programaciones(ProgramacionTurno::query())
            ->findOrFail((int) $datos['programacion_id']);

        if ($programacion->anio !== $anio || $programacion->mes !== $mes) {
            return back()
                ->withInput()
                ->withErrors(['programacion_id' => 'La programación no pertenece al periodo seleccionado.']);
        }

        // Solo se liquidan los empleados del área del usuario.
        $registros = $visibilidad
            ->porEmpleado(TurnoProgramacion::query())
            ->where('programacion_id', $programacion->id)
            ->with('empleado')
            ->orderBy('orden')
            ->orderBy('id')
            ->get();

        $detalles = [];
        $omitidos = [];
        $neto = 0;
        $tDev = 0;
        $recargos = 0;
        $deducciones = 0;

        foreach ($registros as $registro) {
            $empleado = $registro->empleado;

            if (! $empleado instanceof Empleado) {
                continue;
            }

            if (! $empleado->activo) {
                $omitidos[] = [
                    'empleado' => $empleado,
                    'motivo' => 'Empleado inactivo: no se liquida.',
                ];

                continue;
            }

            try {
                $resultado = $liquidador->calcular(
                    empleadoId: $empleado->id,
                    anio: $anio,
                    mes: $mes,
                    modo: $modo,
                    tipoUso: TipoUso::Validacion,
                    areaKey: $areaKey,
                    guardar: $guardar,
                    userId: $request->user()?->id,
                    programacionId: $programacion->id,
                    programacionNombre: (string) $programacion->nombre,
                );
            } catch (\RuntimeException $exception) {
                $omitidos[] = [
                    'empleado' => $empleado,
                    'motivo' => $exception->getMessage(),
                ];

                continue;
            }

            $detalles[] = [
                'empleado' => $empleado,
                'resultado' => $resultado,
            ];

            $neto += $resultado->netoTotal;
            $tDev += $resultado->tDevTotal;
            $recargos += $resultado->recargosExtrasTotal;
            $deducciones += $resultado->deduccionesTotal;
        }

        $audit->calcular('calcular_programacion', [
            'programacion_id' => $programacion->id,
            'programacion' => $programacion->nombre,
            'anio' => $anio,
            'mes' => $mes,
            'modo' => $datos['modo'],
            'guardar' => $guardar,
            'calculados' => count($detalles),
            'omitidos' => count($omitidos),
            'neto_total' => $neto,
        ], $request->user()?->id);

        $vista = $this->datosVista(
            $request,
            null,
            [
                'tipo_liquidacion' => 'programacion',
                'programacion_id' => $programacion->id,
                'empleado_id' => (int) ($datos['empleado_id'] ?? 0) ?: null,
                'anio' => $anio,
                'mes' => $mes,
                'modo' => $datos['modo'],
                'tvf_primera' => (int) ($datos['tvf_primera'] ?? 0),
                'tvf_segunda' => (int) ($datos['tvf_segunda'] ?? 0),
                'area_key' => $areaKey,
                'guardar' => $guardar,
            ],
        );

        $vista['lote'] = [
            'programacion' => $programacion,
            'anio' => $anio,
            'mes' => $mes,
            'modo' => $modo,
            'guardar' => $guardar,
            'detalles' => $detalles,
            'omitidos' => $omitidos,
            'calculados' => count($detalles),
            'neto_total' => $neto,
            't_dev_total' => $tDev,
            'recargos_total' => $recargos,
            'deducciones_total' => $deducciones,
        ];

        return view('modules.nomina.calculadora.index', $vista);
    }

    /**
     * @param  array<string, mixed>|null  $entrada
     * @return array<string, mixed>
     */
    private function datosVista(Request $request, ?ResultadoMes $resultado = null, ?array $entrada = null): array
    {
        $user = $request->user();
        $acceso = app(NominaAccessService::class);
        $visibilidad = NominaVisibility::forUser($user);

        // Solo los empleados del área del usuario aparecen en el selector.
        $empleados = $visibilidad->empleados(Empleado::query())
            ->where('activo', true)
            ->orderBy('nombre')
            ->get();

        $seleccionado = $entrada['empleado_id'] ?? (int) $request->integer('empleado_id');
        $seleccionado = $seleccionado ?: ($empleados->first()->id ?? null);

        // Programaciones disponibles para liquidar en bloque, ya filtradas por
        // área. La etiqueta incluye el periodo porque el nombre solo es único
        // dentro del mes.
        $listadoProgramaciones = $visibilidad->programaciones(ProgramacionTurno::query())
            ->withCount('empleados')
            ->orderByDesc('anio')
            ->orderByDesc('mes')
            ->orderBy('nombre')
            ->get();

        $opcionesProgramaciones = $listadoProgramaciones
            ->mapWithKeys(fn (ProgramacionTurno $programacion): array => [
                (string) $programacion->id => sprintf(
                    '%04d-%02d · %s · %d empleado(s)',
                    $programacion->anio,
                    $programacion->mes,
                    $programacion->nombre,
                    (int) ($programacion->empleados_count ?? 0),
                ),
            ])
            ->all();

        // Periodo de cada programación: al elegirla, el formulario ajusta
        // año y mes para evitar el error de «no pertenece al periodo».
        $periodosProgramaciones = $listadoProgramaciones
            ->mapWithKeys(fn (ProgramacionTurno $programacion): array => [
                (string) $programacion->id => [
                    'anio' => $programacion->anio,
                    'mes' => $programacion->mes,
                ],
            ])
            ->all();

        return [
            'empleados' => $empleados,
            'programaciones' => $opcionesProgramaciones,
            'periodosProgramaciones' => $periodosProgramaciones,
            'tiposNovedad' => TipoNovedad::query()->activo()->orderBy('orden')->get(),
            'modoOptions' => ModoCalculo::options(),
            'areas' => $user ? $acceso->allowedAreas($user) : [],
            'resultado' => $resultado,
            'lote' => null,
            'entrada' => $entrada ?? $this->entradaDesdeRequest($request, $seleccionado),
            'puedeValidar' => $user ? $acceso->canValidate($user) : false,
            'puedeEditarParametros' => $user ? $acceso->canEditParameters($user) : false,
            'puedeExportar' => $user ? $acceso->canExport($user) : false,
            // Sin área asignada no hay empleados ni programaciones que liquidar.
            'sinArea' => ! $visibilidad->tieneAlcance(),
        ];
    }

    /**
     * Estado inicial del formulario, respetando lo enviado cuando hubo errores.
     *
     * Es clave conservar `tipo_liquidacion`: si vuelve siempre a «empleado», el
     * campo con el error (la programación) queda oculto y el usuario no ve qué
     * corregir.
     *
     * @return array<string, mixed>
     */
    private function entradaDesdeRequest(Request $request, ?int $empleadoSeleccionado): array
    {
        $tipo = (string) $request->old('tipo_liquidacion', 'empleado');
        $tipo = in_array($tipo, ['empleado', 'programacion'], true) ? $tipo : 'empleado';

        // Con una liquidación por programación no se fuerza el primer empleado.
        $empleadoId = $request->old('empleado_id');

        if ($tipo === 'empleado') {
            $empleadoId = $empleadoId ?: $empleadoSeleccionado;
        }

        return [
            'tipo_liquidacion' => $tipo,
            'programacion_id' => $request->old('programacion_id') ?: null,
            'empleado_id' => $empleadoId ? (int) $empleadoId : null,
            'anio' => (int) $request->old('anio', $request->integer('anio', now()->year)),
            'mes' => (int) $request->old('mes', $request->integer('mes', now()->month)),
            'modo' => (string) $request->old('modo', ModoCalculo::Exacto->value),
            'tvf_primera' => (int) $request->old('tvf_primera', 0),
            'tvf_segunda' => (int) $request->old('tvf_segunda', 0),
            'area_key' => $request->old('area_key') ?: null,
            // Si hubo un POST previo se respeta la casilla tal como quedó; en la
            // primera carga viene marcada por defecto.
            'guardar' => $request->session()->hasOldInput('_token')
                ? (bool) $request->old('guardar', false)
                : true,
        ];
    }
}
