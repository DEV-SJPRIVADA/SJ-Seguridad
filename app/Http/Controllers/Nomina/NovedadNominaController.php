<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\StoreNovedadNominaRequest;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\Novedad;
use App\Models\Nomina\TipoNovedad;
use App\Services\Nomina\NominaAuditService;
use App\Services\Nomina\NominaVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class NovedadNominaController extends Controller
{
    public function index(Request $request): View
    {
        $visibilidad = NominaVisibility::forUser($request->user());

        // Solo los empleados del área del usuario alimentan el selector.
        $empleados = $visibilidad->empleados(
            Empleado::query()->where('activo', true)->orderBy('nombre')
        )->get();

        $empleadoId = (int) $request->integer('empleado_id');
        $empleadoId = $empleadoId ?: ($empleados->first()->id ?? 0);

        $anio = (int) $request->integer('anio', now()->year);
        $mes = (int) $request->integer('mes', now()->month);

        $inicio = CarbonImmutable::create($anio, $mes, 1);
        $fin = $inicio->endOfMonth();

        $novedades = Novedad::query()
            ->with('tipoNovedad')
            ->where('empleado_id', $empleadoId)
            ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->orderBy('fecha')
            ->get();

        return view('modules.nomina.novedades.index', [
            'empleados' => $empleados,
            'tiposNovedad' => TipoNovedad::query()->activo()->orderBy('orden')->get(),
            'novedades' => $novedades,
            'empleadoId' => $empleadoId,
            'anio' => $anio,
            'mes' => $mes,
            'puedeEditar' => $request->user()?->can('nomina.calcular') ?? false,
            // Sin área asignada el selector llega vacío y la vista lo explica.
            'sinArea' => ! $visibilidad->tieneAlcance(),
        ]);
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

        return redirect()
            ->route('nomina.novedades.index', [
                'empleado_id' => $datos['empleado_id'],
                'anio' => (int) substr((string) $datos['fecha_desde'], 0, 4),
                'mes' => (int) substr((string) $datos['fecha_desde'], 5, 2),
            ])
            ->with('success', 'Novedad(es) registrada(s).');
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

        return redirect()
            ->route('nomina.novedades.index', [
                'empleado_id' => $empleadoId,
                'anio' => $fecha->year,
                'mes' => $fecha->month,
            ])
            ->with('success', 'Novedad eliminada.');
    }
}
