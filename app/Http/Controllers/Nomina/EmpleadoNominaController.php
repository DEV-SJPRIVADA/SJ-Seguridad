<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\StoreEmpleadoNominaRequest;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\EmpleadoSalario;
use App\Services\Nomina\NominaAuditService;
use App\Services\Nomina\NominaVisibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Catálogo de empleados del módulo de nómina.
 *
 * Aislado por área: cada usuario ve y administra solo los empleados de su
 * área (`users.area_key`); un administrador ve todas. La cédula sigue siendo
 * única a nivel global porque identifica a una persona en toda la empresa.
 */
class EmpleadoNominaController extends Controller
{
    public function index(Request $request): View
    {
        $visibilidad = NominaVisibility::forUser($request->user());

        $empleados = $visibilidad->empleados(
            Empleado::query()
                ->with(['salarios' => fn ($query) => $query->orderByDesc('vigente_desde')])
                ->orderBy('nombre')
        )->get();

        return view('modules.nomina.empleados.index', [
            'empleados' => $empleados,
            'puedeEditar' => $request->user()?->can('nomina.parametros') ?? false,
            // El aviso explica por qué el listado está vacío cuando falta el área.
            'sinArea' => ! $visibilidad->tieneAlcance(),
            'areaPropia' => $visibilidad->areaKey(),
            // Solo el administrador elige el área al registrar un empleado.
            'areas' => $visibilidad->sinRestriccion() ? (array) config('access.areas', []) : [],
        ]);
    }

    public function store(StoreEmpleadoNominaRequest $request, NominaAuditService $audit): RedirectResponse
    {
        $datos = $request->validated();
        $visibilidad = NominaVisibility::forUser($request->user());

        // Sin área asignada el registro quedaría invisible para su autor.
        abort_unless(
            $visibilidad->tieneAlcance(),
            403,
            'Su usuario no tiene área asignada; solicite el ajuste a un administrador.',
        );

        // Un administrador puede ubicar el empleado en cualquier área; los demás
        // solo registran dentro de la propia.
        $areaKey = $visibilidad->sinRestriccion()
            ? (filled($datos['area_key'] ?? null) ? (string) $datos['area_key'] : null)
            : $visibilidad->areaKey();

        $empleado = DB::transaction(function () use ($datos, $request, $areaKey): Empleado {
            $empleado = Empleado::query()->create([
                // El empleado pertenece al área de quien lo registra.
                'area_key' => $areaKey,
                'cedula' => strtoupper(trim($datos['cedula'])),
                'nombre' => mb_strtoupper(trim($datos['nombre']), 'UTF-8'),
                'activo' => true,
                'notas' => $datos['notas'] ?? null,
            ]);

            EmpleadoSalario::query()->create([
                'empleado_id' => $empleado->id,
                'salario' => (int) $datos['salario'],
                'deducciones_fijas_quincena' => (int) ($datos['deducciones_fijas_quincena'] ?? 0),
                'vigente_desde' => $datos['vigente_desde'],
                'vigente_hasta' => null,
                'created_by' => $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ]);

            return $empleado;
        });

        $audit->registro('empleados', 'crear', [
            'empleado_id' => $empleado->id,
            'cedula' => $empleado->cedula,
            'area_key' => $empleado->area_key,
            'salario' => (int) $datos['salario'],
            'vigente_desde' => $datos['vigente_desde'],
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.empleados.index')
            ->with('success', 'Empleado de nómina registrado.');
    }

    public function toggleActivo(Request $request, Empleado $empleado, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.parametros'), 403);

        // No se puede cambiar el estado de un empleado de otra área.
        abort_unless(NominaVisibility::forUser($request->user())->puedeOperarEmpleado($empleado), 403);

        $empleado->update(['activo' => ! $empleado->activo]);

        $audit->registro('empleados', $empleado->activo ? 'activar' : 'inactivar', [
            'empleado_id' => $empleado->id,
            'cedula' => $empleado->cedula,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.empleados.index')
            ->with('success', $empleado->activo ? 'Empleado activado.' : 'Empleado inactivado.');
    }
}
