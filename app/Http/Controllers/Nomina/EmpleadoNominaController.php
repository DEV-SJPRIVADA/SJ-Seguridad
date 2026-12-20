<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\StoreEmpleadoNominaRequest;
use App\Http\Requests\Nomina\UpdateEmpleadoNominaRequest;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\EmpleadoSalario;
use App\Services\Nomina\NominaAuditService;
use App\Services\Nomina\NominaVisibility;
use Carbon\CarbonImmutable;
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
                // El histórico de liquidaciones bloquea el borrado del empleado.
                ->withCount('liquidaciones')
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

    /**
     * Edita el empleado y, si el salario cambió, abre una nueva vigencia.
     *
     * La cédula no se toca (identifica a la persona). Cuando el salario o la
     * deducción cambian y la fecha elegida es posterior a la vigencia actual,
     * se cierra la vigencia anterior el día anterior y se crea una nueva; así
     * el histórico de periodos ya liquidados conserva su salario.
     */
    public function update(UpdateEmpleadoNominaRequest $request, Empleado $empleado, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.parametros'), 403);

        $visibilidad = NominaVisibility::forUser($request->user());

        // No se edita un empleado de otra área.
        abort_unless($visibilidad->puedeOperarEmpleado($empleado), 403);

        $datos = $request->validated();

        // El área solo la mueve un administrador; el resto conserva la actual.
        $areaKey = $empleado->area_key;

        if ($visibilidad->sinRestriccion() && array_key_exists('area_key', $datos)) {
            $areaKey = filled($datos['area_key']) ? (string) $datos['area_key'] : null;
        }

        $cambios = DB::transaction(function () use ($datos, $request, $empleado, $areaKey): array {
            $antes = [
                'nombre' => $empleado->nombre,
                'area_key' => $empleado->area_key,
                'notas' => $empleado->notas,
            ];

            $empleado->update([
                'nombre' => mb_strtoupper(trim($datos['nombre']), 'UTF-8'),
                'area_key' => $areaKey,
                'notas' => $datos['notas'] ?? null,
            ]);

            $vigencia = $this->guardarSalario($request, $empleado, $datos);

            return [
                'antes' => $antes,
                'vigencia_id' => $vigencia->id,
                'nueva_vigencia' => $vigencia->wasRecentlyCreated,
            ];
        });

        $audit->registro('empleados', 'editar', [
            'empleado_id' => $empleado->id,
            'cedula' => $empleado->cedula,
            'antes' => $cambios['antes'],
            'despues' => [
                'nombre' => $empleado->nombre,
                'area_key' => $empleado->area_key,
                'notas' => $empleado->notas,
            ],
            'salario' => (int) $datos['salario'],
            'deducciones_fijas_quincena' => (int) ($datos['deducciones_fijas_quincena'] ?? 0),
            'vigente_desde' => $datos['vigente_desde'],
            'salario_vigencia_id' => $cambios['vigencia_id'],
            'nueva_vigencia' => $cambios['nueva_vigencia'],
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.empleados.index')
            ->with('success', $cambios['nueva_vigencia']
                ? 'Empleado actualizado. El nuevo salario rige desde la fecha indicada.'
                : 'Empleado actualizado.');
    }

    /**
     * Guarda el salario editado.
     *
     * - Sin cambios en salario, deducción ni fecha: no se toca la vigencia
     *   (editar solo el nombre o las notas no mueve nada).
     * - Con cambio de valores y fecha posterior a la vigencia actual: cierra la
     *   anterior (`vigente_hasta` = día anterior) y crea una nueva con historial.
     * - Con corrección de fecha (o ajuste con la misma fecha): mueve el inicio
     *   del tramo vigente en el mismo registro; si se adelanta, recorta el tramo
     *   anterior para no dejar vigencias solapadas.
     *
     * @param  array<string, mixed>  $datos
     */
    private function guardarSalario(Request $request, Empleado $empleado, array $datos): EmpleadoSalario
    {
        $salario = (int) $datos['salario'];
        $deducciones = (int) ($datos['deducciones_fijas_quincena'] ?? 0);
        $fecha = CarbonImmutable::parse((string) $datos['vigente_desde'], 'America/Bogota');

        $vigente = $empleado->salarios()
            ->orderByDesc('vigente_desde')
            ->orderByDesc('id')
            ->first();

        // Sin registro previo (datos heredados): se crea la primera vigencia.
        if (! $vigente instanceof EmpleadoSalario) {
            return EmpleadoSalario::query()->create([
                'empleado_id' => $empleado->id,
                'salario' => $salario,
                'deducciones_fijas_quincena' => $deducciones,
                'vigente_desde' => $fecha->toDateString(),
                'vigente_hasta' => null,
                'created_by' => $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ]);
        }

        $cambioValores = $salario !== (int) $vigente->salario
            || $deducciones !== (int) $vigente->deducciones_fijas_quincena;

        $inicioActual = CarbonImmutable::parse($vigente->vigente_desde->toDateString(), 'America/Bogota');
        $cambioFecha = ! $fecha->equalTo($inicioActual);

        // Solo cambió el nombre, el área o las notas: el salario y la fecha quedan intactos.
        if (! $cambioValores && ! $cambioFecha) {
            return $vigente;
        }

        // Cambio de salario con fecha posterior: se conserva el tramo anterior.
        if ($cambioValores && $fecha->greaterThan($inicioActual)) {
            $vigente->update([
                'vigente_hasta' => $fecha->subDay()->toDateString(),
                'updated_by' => $request->user()?->id,
            ]);

            return EmpleadoSalario::query()->create([
                'empleado_id' => $empleado->id,
                'salario' => $salario,
                'deducciones_fijas_quincena' => $deducciones,
                'vigente_desde' => $fecha->toDateString(),
                'vigente_hasta' => null,
                'created_by' => $request->user()?->id,
                'updated_by' => $request->user()?->id,
            ]);
        }

        // Corrección de la fecha (o ajuste con la misma fecha): se mueve el inicio
        // del tramo vigente. Si se adelanta, el tramo anterior se recorta para no
        // quedar solapado.
        if ($cambioFecha && $fecha->lessThan($inicioActual)) {
            $empleado->salarios()
                ->whereKeyNot($vigente->getKey())
                ->whereDate('vigente_desde', '<', $fecha->toDateString())
                ->where(function ($query) use ($fecha): void {
                    $query->whereNull('vigente_hasta')
                        ->orWhereDate('vigente_hasta', '>=', $fecha->toDateString());
                })
                ->update(['vigente_hasta' => $fecha->subDay()->toDateString()]);
        }

        $vigente->update([
            'salario' => $salario,
            'deducciones_fijas_quincena' => $deducciones,
            'vigente_desde' => $fecha->toDateString(),
            'updated_by' => $request->user()?->id,
        ]);

        return $vigente;
    }

    /**
     * Elimina un empleado del catálogo cuando no tiene histórico.
     *
     * Las liquidaciones guardadas son la evidencia de una validación: si
     * existen, el borrado se rechaza y se sugiere inactivar al empleado. Sin
     * histórico, turnos, novedades, TVF, programación y salarios se eliminan en
     * cascada por las claves foráneas.
     */
    public function destroy(Request $request, Empleado $empleado, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.parametros'), 403);

        $visibilidad = NominaVisibility::forUser($request->user());

        // No se elimina un empleado de otra área.
        abort_unless($visibilidad->puedeOperarEmpleado($empleado), 403);

        $liquidaciones = $empleado->liquidaciones()->count();

        if ($liquidaciones > 0) {
            return redirect()
                ->route('nomina.empleados.index')
                ->with('error', sprintf(
                    'No se puede eliminar a %s: tiene %d liquidación(es) en el histórico. Inactívelo para retirarlo de los listados.',
                    $empleado->nombre,
                    $liquidaciones,
                ));
        }

        // Resumen previo: tras el borrado ya no se puede consultar.
        $resumen = [
            'empleado_id' => $empleado->id,
            'cedula' => $empleado->cedula,
            'nombre' => $empleado->nombre,
            'area_key' => (string) ($empleado->area_key ?? ''),
            'turnos' => $empleado->turnos()->count(),
            'novedades' => $empleado->novedades()->count(),
            'tvf_quincenas' => $empleado->tvfQuincenas()->count(),
            'salarios' => $empleado->salarios()->count(),
        ];

        $empleado->delete();

        $audit->registro('empleados', 'eliminar', $resumen, $request->user()?->id);

        return redirect()
            ->route('nomina.empleados.index')
            ->with('success', sprintf('Empleado %s eliminado del catálogo.', $resumen['nombre']));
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
