<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\StoreNovedadNominaRequest;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\Novedad;
use App\Models\Nomina\TipoNovedad;
use App\Services\Nomina\NominaAuditService;
use App\Services\Nomina\NominaVisibility;
use App\Services\Nomina\NovedadNominaDatatableService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Novedades de nómina.
 *
 * El listado es solo de consulta (filtros + DataTable server-side). La captura
 * vive en Turnos: por día desde el modal de la celda y por rango de días desde
 * la barra del periodo.
 */
class NovedadNominaController extends Controller
{
    public function index(Request $request): View
    {
        $visibilidad = NominaVisibility::forUser($request->user());

        // Solo los empleados del área del usuario alimentan los filtros.
        $empleados = $visibilidad->empleados(
            Empleado::query()->where('activo', true)->orderBy('nombre')
        )->get();

        $filtros = $this->filtros($request);

        // Catálogo de tipos en su orden de captura (comparten el mismo select).
        $tiposNovedad = TipoNovedad::query()->orderBy('orden')->orderBy('nombre')->get();

        return view('modules.nomina.novedades.index', [
            'empleados' => $empleados,
            'filtros' => $filtros,
            'opcionesEmpleados' => $empleados
                ->mapWithKeys(fn (Empleado $empleado): array => [
                    (string) $empleado->id => $empleado->cedula.' · '.$empleado->nombre,
                ])
                ->all(),
            'opcionesTipos' => $tiposNovedad
                ->mapWithKeys(fn (TipoNovedad $tipo): array => [(string) $tipo->id => $tipo->nombre])
                ->all(),
            'datatableUrl' => route('nomina.novedades.datatable', array_filter($filtros)),
            'hasActiveFilters' => $request->hasAny(['empleado_id', 'tipo_novedad_id', 'desde', 'hasta']),
            'puedeEliminar' => $request->user()?->can('nomina.calcular') ?? false,
            // Sin área asignada el listado llega vacío y la vista lo explica.
            'sinArea' => ! $visibilidad->tieneAlcance(),
        ]);
    }

    public function datatable(
        Request $request,
        NovedadNominaDatatableService $datatable,
    ): JsonResponse {
        return $datatable->novedades(
            $request,
            $this->filtros($request),
            NominaVisibility::forUser($request->user()),
            $request->user()?->can('nomina.calcular') ?? false,
        );
    }

    public function store(StoreNovedadNominaRequest $request, NominaAuditService $audit): RedirectResponse
    {
        $datos = $request->validated();

        // La novedad solo puede registrarse sobre un empleado del área propia.
        $empleado = Empleado::query()->findOrFail($datos['empleado_id']);
        abort_unless(
            NominaVisibility::forUser($request->user())->puedeOperarEmpleado($empleado),
            403,
            'El empleado no pertenece a su área.',
        );

        $tipo = TipoNovedad::query()->findOrFail($datos['tipo_novedad_id']);

        $dias = DB::transaction(function () use ($datos, $tipo, $request): int {
            $desde = CarbonImmutable::parse($datos['fecha_desde'])->startOfDay();
            $hasta = CarbonImmutable::parse($datos['fecha_hasta'])->startOfDay();

            $dias = 0;

            for ($fecha = $desde; $fecha->lessThanOrEqualTo($hasta); $fecha = $fecha->addDay()) {
                Novedad::query()->updateOrCreate(
                    [
                        'empleado_id' => $datos['empleado_id'],
                        'fecha' => $fecha->toDateString(),
                        'tipo_novedad_id' => $tipo->id,
                    ],
                    [
                        'descuenta_auxilio' => $tipo->descuenta_auxilio,
                        'afecta_salario' => $tipo->afecta_salario,
                        'afecta_base_horas' => $tipo->afecta_base_horas,
                        'notas' => $datos['notas'] ?? null,
                        'created_by' => $request->user()?->id,
                    ],
                );

                $dias++;
            }

            return $dias;
        });

        $audit->registro('novedades', 'crear', [
            'empleado_id' => (int) $datos['empleado_id'],
            'tipo_novedad_id' => $tipo->id,
            'tipo' => $tipo->nombre,
            'fecha_desde' => $datos['fecha_desde'],
            'fecha_hasta' => $datos['fecha_hasta'],
            'dias' => $dias,
        ], $request->user()?->id);

        // La captura vive en Turnos: se vuelve al periodo de la fecha registrada.
        return redirect()
            ->route('nomina.turnos.index', [
                'anio' => (int) substr((string) $datos['fecha_desde'], 0, 4),
                'mes' => (int) substr((string) $datos['fecha_desde'], 5, 2),
            ])
            ->with('success', $dias === 1
                ? 'Novedad registrada.'
                : sprintf('Se registraron %d días de novedad.', $dias));
    }

    public function destroy(Request $request, Novedad $novedad, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.calcular'), 403);

        // No se eliminan novedades de empleados de otra área.
        abort_unless(
            NominaVisibility::forUser($request->user())->puedeOperarEmpleado($novedad->empleado),
            403,
            'La novedad pertenece a un empleado de otra área.',
        );

        $empleadoId = $novedad->empleado_id;
        $fecha = $novedad->fecha;

        $novedad->delete();

        $audit->registro('novedades', 'eliminar', [
            'empleado_id' => $empleadoId,
            'fecha' => $fecha->toDateString(),
            'novedad_id' => $novedad->id,
        ], $request->user()?->id);

        // Se vuelve al listado conservando los filtros del referer (mismo querystring).
        return redirect()
            ->back(fallback: route('nomina.novedades.index', [
                'desde' => $fecha->copy()->startOfMonth()->toDateString(),
                'hasta' => $fecha->copy()->endOfMonth()->toDateString(),
            ]))
            ->with('success', 'Novedad eliminada.');
    }

    /**
     * Filtros del listado; sin fechas se usa el mes en curso.
     *
     * @return array{empleado_id:int|null, tipo_novedad_id:int|null, desde:string, hasta:string}
     */
    private function filtros(Request $request): array
    {
        $hoy = CarbonImmutable::now('America/Bogota');

        $desde = trim((string) $request->string('desde'));
        $hasta = trim((string) $request->string('hasta'));

        $desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) === 1
            ? $desde
            : $hoy->startOfMonth()->toDateString();

        $hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) === 1
            ? $hasta
            : $hoy->endOfMonth()->toDateString();

        return [
            'empleado_id' => $request->filled('empleado_id') ? $request->integer('empleado_id') : null,
            'tipo_novedad_id' => $request->filled('tipo_novedad_id') ? $request->integer('tipo_novedad_id') : null,
            'desde' => $desde,
            'hasta' => $hasta,
        ];
    }
}
