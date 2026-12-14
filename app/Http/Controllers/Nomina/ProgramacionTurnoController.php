<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\ProgramacionTurnoRequest;
use App\Models\Nomina\ProgramacionTurno;
use App\Services\Nomina\NominaAuditService;
use App\Services\Nomina\NominaVisibility;
use App\Services\Nomina\ProgramacionTurnoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * CRUD de programaciones con nombre de turnos por mes.
 *
 * Requiere el mismo permiso con el que se capturan turnos (`nomina.calcular`);
 * las programaciones se administran desde la vista de Turnos.
 */
class ProgramacionTurnoController extends Controller
{
    public function store(
        ProgramacionTurnoRequest $request,
        ProgramacionTurnoService $service,
        NominaAuditService $audit,
    ): RedirectResponse {
        abort_unless($request->user()?->can('nomina.calcular') ?? false, 403);

        $datos = $request->validated();
        $visibilidad = NominaVisibility::forUser($request->user());
        $programacion = $service->crear($datos, $request->user(), $visibilidad->areaKey());

        $audit->registro('programaciones', 'crear', [
            'programacion_id' => $programacion->id,
            'nombre' => $programacion->nombre,
            'anio' => $programacion->anio,
            'mes' => $programacion->mes,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.turnos.index', [
                'anio' => $programacion->anio,
                'mes' => $programacion->mes,
                'programacion_id' => $programacion->id,
            ])
            ->with('success', "Programación «{$programacion->nombre}» creada.");
    }

    public function update(
        ProgramacionTurnoRequest $request,
        ProgramacionTurno $programacion,
        ProgramacionTurnoService $service,
        NominaAuditService $audit,
    ): RedirectResponse {
        abort_unless($request->user()?->can('nomina.calcular') ?? false, 403);

        // La programación debe pertenecer al área del usuario.
        $visibilidad = NominaVisibility::forUser($request->user());
        $programacion = $visibilidad
            ->programaciones(ProgramacionTurno::query())
            ->findOrFail($programacion->id);

        $anterior = $programacion->nombre;
        $programacion = $service->actualizar($programacion, $request->validated(), $request->user());

        $audit->registro('programaciones', 'actualizar', [
            'programacion_id' => $programacion->id,
            'nombre_anterior' => $anterior,
            'nombre' => $programacion->nombre,
            'anio' => $programacion->anio,
            'mes' => $programacion->mes,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.turnos.index', [
                'anio' => $programacion->anio,
                'mes' => $programacion->mes,
                'programacion_id' => $programacion->id,
            ])
            ->with('success', 'Programación actualizada.');
    }

    public function destroy(
        ProgramacionTurno $programacion,
        ProgramacionTurnoService $service,
        NominaAuditService $audit,
        Request $request,
    ): RedirectResponse {
        abort_unless($request->user()?->can('nomina.calcular') ?? false, 403);

        // El borrado en cascada solo puede alcanzar la programación propia.
        $programacion = NominaVisibility::forUser($request->user())
            ->programaciones(ProgramacionTurno::query())
            ->findOrFail($programacion->id);

        $resultado = $service->eliminar($programacion);

        $audit->registro('programaciones', 'eliminar', [
            'nombre' => $resultado['nombre'],
            'anio' => $resultado['anio'],
            'mes' => $resultado['mes'],
            'empleados' => $resultado['empleados'],
            'turnos' => $resultado['turnos'],
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.turnos.index', [
                'anio' => $resultado['anio'],
                'mes' => $resultado['mes'],
            ])
            ->with('success', sprintf(
                'Programación «%s» eliminada: %d empleado(s) y %d turno(s) del mes.',
                $resultado['nombre'],
                $resultado['empleados'],
                $resultado['turnos'],
            ));
    }
}
