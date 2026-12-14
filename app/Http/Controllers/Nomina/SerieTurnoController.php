<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\AplicarSerieTurnoRequest;
use App\Http\Requests\Nomina\SerieTurnoRequest;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\SerieTurno;
use App\Services\Nomina\AplicadorSerieTurnos;
use App\Services\Nomina\NominaAuditService;
use App\Services\Nomina\NominaVisibility;
use App\Services\Nomina\SerieTurnoService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Series reutilizables de turnos: CRUD, previsualización y aplicación.
 *
 * Crear y editar exige `nomina.parametros.edit`; aplicar exige `nomina.validar`
 * (gate `nomina.calcular`). La serie no queda vinculada a los turnos aplicados.
 */
class SerieTurnoController extends Controller
{
    public function store(
        SerieTurnoRequest $request,
        SerieTurnoService $service,
        NominaAuditService $audit,
    ): JsonResponse {
        $serie = $service->crear($request->validated(), $request->user());

        $audit->parametros('serie_crear', $this->metadataSerie($serie), $request->user()?->id);

        return response()->json([
            'ok' => true,
            'serie' => $service->payload($serie),
        ], 201);
    }

    public function update(
        SerieTurnoRequest $request,
        SerieTurno $serie,
        SerieTurnoService $service,
        NominaAuditService $audit,
    ): JsonResponse {
        $serie = $service->actualizar($serie, $request->validated(), $request->user());

        $audit->parametros('serie_actualizar', $this->metadataSerie($serie), $request->user()?->id);

        return response()->json([
            'ok' => true,
            'serie' => $service->payload($serie),
        ]);
    }

    public function destroy(
        Request $request,
        SerieTurno $serie,
        NominaAuditService $audit,
    ): JsonResponse {
        abort_unless($request->user()?->can('nomina.parametros') ?? false, 403);

        $serie->loadMissing('dias');
        $metadata = $this->metadataSerie($serie);

        // Los turnos ya aplicados no dependen de la serie y se conservan.
        $serie->delete();

        $audit->parametros('serie_eliminar', $metadata, $request->user()?->id);

        return response()->json(['ok' => true]);
    }

    public function preview(
        AplicarSerieTurnoRequest $request,
        SerieTurno $serie,
        AplicadorSerieTurnos $aplicador,
    ): JsonResponse {
        $datos = $request->validated();
        // Aplicar o previsualizar una serie exige un empleado del área propia.
        $empleado = NominaVisibility::forUser($request->user())
            ->empleados(Empleado::query())
            ->findOrFail((int) $datos['empleado_id']);

        $resumen = $aplicador->resumen(
            $serie,
            $empleado,
            (string) $datos['fecha'],
            (string) $datos['alcance'],
        );

        return response()->json([
            'ok' => true,
            'resumen' => $resumen,
        ]);
    }

    public function aplicar(
        AplicarSerieTurnoRequest $request,
        SerieTurno $serie,
        AplicadorSerieTurnos $aplicador,
        NominaAuditService $audit,
    ): RedirectResponse {
        $datos = $request->validated();
        $empleado = NominaVisibility::forUser($request->user())
            ->empleados(Empleado::query())
            ->findOrFail((int) $datos['empleado_id']);

        $resumen = $aplicador->aplicar(
            $serie,
            $empleado,
            (string) $datos['fecha'],
            (string) $datos['alcance'],
            $request->user()?->id,
            filled($datos['programacion_id'] ?? null) ? (int) $datos['programacion_id'] : null,
        );

        $audit->registro('turnos', 'aplicar_serie', [
            'serie_id' => $serie->id,
            'serie' => $serie->nombre,
            'empleado_id' => $empleado->id,
            'empleado' => $empleado->nombre,
            'desde' => $resumen['desde'],
            'hasta' => $resumen['hasta'],
            'alcance' => $resumen['alcance'],
            'dias' => $resumen['dias_totales'],
            'dias_con_turnos' => $resumen['dias_con_turnos'],
            'dias_descanso' => $resumen['dias_descanso'],
            'turnos' => $resumen['turnos'],
            'dias_reemplazados' => $resumen['dias_existentes'],
            'turnos_reemplazados' => $resumen['turnos_existentes'],
            'meses_programados' => count($resumen['meses_faltantes']),
        ], $request->user()?->id);

        $inicio = CarbonImmutable::parse((string) $resumen['desde'], 'America/Bogota');
        $desde = $inicio->format('d/m/Y');
        $hasta = CarbonImmutable::parse((string) $resumen['hasta'], 'America/Bogota')->format('d/m/Y');

        $mensaje = sprintf(
            'Serie «%s» aplicada a %s del %s al %s: %d día(s) y %d turno(s).',
            $serie->nombre,
            $empleado->nombre,
            $desde,
            $hasta,
            $resumen['dias_totales'],
            $resumen['turnos'],
        );

        if ($resumen['dias_existentes'] > 0) {
            $mensaje .= sprintf(
                ' Se reemplazaron los turnos previos de %d día(s).',
                $resumen['dias_existentes'],
            );
        }

        return redirect()
            ->route('nomina.turnos.index', array_filter([
                'anio' => $inicio->year,
                'mes' => $inicio->month,
                'programacion_id' => filled($datos['programacion_id'] ?? null) ? (int) $datos['programacion_id'] : null,
            ], static fn (mixed $valor): bool => $valor !== null))
            ->with('success', $mensaje);
    }

    /**
     * @return array<string, mixed>
     */
    private function metadataSerie(SerieTurno $serie): array
    {
        $dias = $serie->dias;

        return [
            'serie_id' => $serie->id,
            'nombre' => $serie->nombre,
            'dias' => $dias->count(),
            'con_turnos' => $dias->where('descanso', false)->count(),
            'descansos' => $dias->where('descanso', true)->count(),
        ];
    }
}
