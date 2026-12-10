<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\StoreEmpleadoNominaRequest;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\EmpleadoSalario;
use App\Services\Nomina\NominaAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmpleadoNominaController extends Controller
{
    public function index(Request $request): View
    {
        $empleados = Empleado::query()
            ->with(['salarios' => fn ($query) => $query->orderByDesc('vigente_desde')])
            ->orderBy('nombre')
            ->get();

        return view('modules.nomina.empleados.index', [
            'empleados' => $empleados,
            'puedeEditar' => $request->user()?->can('nomina.parametros') ?? false,
        ]);
    }

    public function store(StoreEmpleadoNominaRequest $request, NominaAuditService $audit): RedirectResponse
    {
        $datos = $request->validated();

        $empleado = DB::transaction(function () use ($datos, $request): Empleado {
            $empleado = Empleado::query()->create([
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
