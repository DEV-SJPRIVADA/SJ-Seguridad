<?php

namespace App\Http\Controllers\Nomina;

use App\Exports\NominaLiquidacionesExport;
use App\Http\Controllers\Controller;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\Liquidacion;
use App\Services\Nomina\NominaAuditService;
use App\Services\Nomina\NominaDatatableService;
use App\Services\Nomina\NominaVisibility;
use App\Support\Nomina\QuincenaDetallePresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LiquidacionNominaController extends Controller
{
    public function index(Request $request): View
    {
        $visibilidad = NominaVisibility::forUser($request->user());

        // Solo los empleados del área del usuario alimentan el filtro.
        $empleados = $visibilidad->empleados(Empleado::query())->orderBy('nombre')->get();

        // Nombres de programación conservados como snapshot en el histórico.
        $programaciones = $visibilidad->liquidaciones(Liquidacion::query())
            ->whereNotNull('programacion_nombre')
            ->distinct()
            ->orderBy('programacion_nombre')
            ->pluck('programacion_nombre')
            ->filter()
            ->values()
            ->all();

        return view('modules.nomina.liquidaciones.index', [
            'empleados' => $empleados,
            'programaciones' => $programaciones,
            'filtros' => [
                'empleado_id' => (int) $request->integer('empleado_id'),
                'anio' => (int) $request->integer('anio'),
                'mes' => (int) $request->integer('mes'),
                'programacion' => trim((string) $request->string('programacion')),
            ],
            'puedeExportar' => $request->user()?->can('nomina.exportar') ?? false,
            // Eliminar del histórico corrige validaciones: misma regla que capturar.
            'puedeEliminar' => $request->user()?->can('nomina.calcular') ?? false,
            // Sin área asignada el histórico llega vacío y la vista lo explica.
            'sinArea' => ! $visibilidad->tieneAlcance(),
        ]);
    }

    public function datatable(Request $request, NominaDatatableService $datatable): JsonResponse
    {
        return $datatable->liquidaciones(
            $request,
            $this->filtros($request),
            NominaVisibility::forUser($request->user()),
            $request->user()?->can('nomina.calcular') ?? false,
        );
    }

    /**
     * Elimina una quincena del histórico.
     *
     * Sirve para corregir una validación mal guardada; el cálculo se puede
     * volver a generar desde la calculadora. Respeta el aislamiento por área
     * (404 si es de otra área) y deja rastro en la auditoría con el resumen
     * del registro eliminado, porque el detalle ya no podrá consultarse.
     */
    public function destroy(Request $request, Liquidacion $liquidacion, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.calcular'), 403);

        $liquidacion = $this->autorizado($request, $liquidacion)->load('empleado:id,cedula,nombre');

        $resumen = [
            'liquidacion_id' => $liquidacion->id,
            'empleado_id' => (int) $liquidacion->empleado_id,
            'empleado' => (string) ($liquidacion->empleado?->nombre ?? ''),
            'cedula' => (string) ($liquidacion->empleado?->cedula ?? ''),
            'anio' => (int) $liquidacion->anio,
            'mes' => (int) $liquidacion->mes,
            'quincena' => (int) $liquidacion->quincena,
            'tipo_uso' => (string) $liquidacion->tipo_uso,
            'area_key' => (string) ($liquidacion->area_key ?? ''),
            'programacion' => (string) ($liquidacion->programacion_nombre ?? ''),
            'neto' => (int) $liquidacion->neto,
        ];

        $liquidacion->delete();

        $audit->registro('liquidaciones', 'eliminar', $resumen, $request->user()?->id);

        // Se vuelve al histórico conservando los filtros del referer.
        return redirect()
            ->back(fallback: route('nomina.liquidaciones.index'))
            ->with('success', sprintf(
                'Liquidación de %s · %04d-%02d · Q%d eliminada.',
                $resumen['empleado'] !== '' ? $resumen['empleado'] : 'empleado',
                $resumen['anio'],
                $resumen['mes'],
                $resumen['quincena'],
            ));
    }

    /**
     * Detalle de una quincena guardada para el modal del histórico.
     *
     * El cuerpo económico y el día a día salen de `detalle_json`; las columnas
     * de la fila se envían como respaldo por si un registro viejo no lo tiene.
     */
    public function show(Request $request, Liquidacion $liquidacion): JsonResponse
    {
        $liquidacion = $this->autorizado($request, $liquidacion)
            ->load(['empleado:id,cedula,nombre', 'createdBy:id,name']);

        $detalle = is_array($liquidacion->detalle_json) && $liquidacion->detalle_json !== []
            ? $liquidacion->detalle_json
            : null;

        // Sin detalle guardado (registros previos) se pinta solo el resumen de columnas.
        $normalizado = QuincenaDetallePresenter::desdeArray($detalle ?? $this->detalleDesdeColumnas($liquidacion));

        return response()->json([
            'id' => $liquidacion->id,
            'empleado' => (string) ($liquidacion->empleado?->nombre ?? ''),
            'cedula' => (string) ($liquidacion->empleado?->cedula ?? ''),
            'periodo' => sprintf('%04d-%02d', $liquidacion->anio, $liquidacion->mes),
            'periodo_label' => $this->periodoLegible($liquidacion),
            'quincena' => (int) $liquidacion->quincena,
            'quincena_label' => 'Q'.$liquidacion->quincena,
            'modo' => (string) $liquidacion->modo_calculo,
            'area' => (string) ($liquidacion->area_key ?? ''),
            'programacion' => (string) ($liquidacion->programacion_nombre ?? ''),
            'calculado_at' => $liquidacion->calculado_at?->format('Y-m-d H:i'),
            'autor' => (string) ($liquidacion->createdBy?->name ?? ''),
            'neto' => (int) $liquidacion->neto,
            // Marca si el registro conserva el desglose por día.
            'sin_detalle' => $detalle === null,
            // El cuerpo se renderiza con el mismo partial de la calculadora.
            'html' => view('modules.nomina.calculadora.partials.quincena-cuerpo', [
                'detalle' => $normalizado,
            ])->render(),
            'puede_exportar' => $request->user()?->can('nomina.exportar') ?? false,
            // Ruta relativa: no depende de que APP_URL coincida con el host real.
            'export_url' => route('nomina.liquidaciones.export-one', $liquidacion, absolute: false),
        ]);
    }

    /**
     * Detalle mínimo armado con las columnas de la fila.
     *
     * Sirve para liquidaciones anteriores a `detalle_json`: la tarjeta muestra
     * los totales y avisa que no hay desglose por día.
     *
     * @return array<string, mixed>
     */
    private function detalleDesdeColumnas(Liquidacion $liquidacion): array
    {
        return [
            'anio' => $liquidacion->anio,
            'mes' => $liquidacion->mes,
            'quincena' => $liquidacion->quincena,
            'modo' => $liquidacion->modo_calculo,
            'area_key' => $liquidacion->area_key,
            'empleado' => [
                'nombre' => (string) ($liquidacion->empleado?->nombre ?? ''),
                'cedula' => (string) ($liquidacion->empleado?->cedula ?? ''),
            ],
            'valores' => [
                'salario_base' => $liquidacion->salario_base,
                'salario_quincena' => $liquidacion->salario_quincena,
                'total_recargos' => $liquidacion->total_recargos,
                'total_extras' => $liquidacion->total_extras,
                't_dev' => $liquidacion->t_dev,
                'auxilio' => $liquidacion->auxilio,
                'tvf' => $liquidacion->tvf,
                'dias_novedad' => $liquidacion->dias_novedad,
                'ibc' => $liquidacion->ibc,
                'salud' => $liquidacion->salud,
                'pension' => $liquidacion->pension,
                'otras_deducciones' => $liquidacion->otras_deducciones,
                'neto' => $liquidacion->neto,
            ],
            'dias' => [],
            'sumatoria' => [],
            'advertencias' => [],
        ];
    }

    public function export(Request $request, NominaDatatableService $datatable): StreamedResponse
    {
        abort_unless($request->user()?->can('nomina.exportar'), 403);

        $query = $datatable->filteredQuery(
            $this->filtros($request),
            NominaVisibility::forUser($request->user()),
        );

        $titulo = 'Liquidaciones de nómina';

        if ($request->filled('anio')) {
            $titulo .= ' · '.$request->integer('anio');

            if ($request->filled('mes')) {
                $titulo .= '-'.str_pad((string) $request->integer('mes'), 2, '0', STR_PAD_LEFT);
            }
        }

        return (new NominaLiquidacionesExport($query, 'nomina_liquidaciones.xlsx', $titulo))->download();
    }

    /**
     * Exporta una sola quincena del histórico (mismas tres hojas del export general).
     */
    public function exportOne(Request $request, Liquidacion $liquidacion): StreamedResponse
    {
        abort_unless($request->user()?->can('nomina.exportar'), 403);

        $liquidacion = $this->autorizado($request, $liquidacion)->load('empleado:id,cedula,nombre');

        $archivo = sprintf(
            'nomina_liquidacion_%s_%04d-%02d_Q%d.xlsx',
            preg_replace('/[^A-Za-z0-9\-]/', '', (string) ($liquidacion->empleado?->cedula ?? 'empleado')),
            $liquidacion->anio,
            $liquidacion->mes,
            $liquidacion->quincena,
        );

        $titulo = sprintf(
            'Liquidación · %s · %04d-%02d · Q%d',
            (string) ($liquidacion->empleado?->nombre ?? ''),
            $liquidacion->anio,
            $liquidacion->mes,
            $liquidacion->quincena,
        );

        return (new NominaLiquidacionesExport(
            Liquidacion::query()->whereKey($liquidacion->id),
            $archivo,
            $titulo,
        ))->download();
    }

    /**
     * Limita la liquidación al alcance del usuario.
     *
     * Se filtra por `area_key` (la liquidación guarda su propia área) y se
     * responde 404 cuando pertenece a otra: no se revela su existencia.
     */
    private function autorizado(Request $request, Liquidacion $liquidacion): Liquidacion
    {
        $visible = NominaVisibility::forUser($request->user())
            ->liquidaciones(Liquidacion::query())
            ->whereKey($liquidacion->id)
            ->first();

        abort_unless($visible instanceof Liquidacion, 404);

        return $visible;
    }

    /**
     * Etiqueta del periodo para la cabecera del modal («Enero 2026 · Q1»).
     */
    private function periodoLegible(Liquidacion $liquidacion): string
    {
        $mes = ucfirst(
            CarbonImmutable::create($liquidacion->anio, $liquidacion->mes, 1)
                ->locale('es')
                ->monthName
        );

        return sprintf('%s %d · Q%d', $mes, $liquidacion->anio, $liquidacion->quincena);
    }

    /**
     * @return array{empleado_id:int|null, anio:int|null, mes:int|null, programacion:string|null}
     */
    private function filtros(Request $request): array
    {
        $programacion = trim((string) $request->string('programacion'));

        return [
            'empleado_id' => $request->filled('empleado_id') ? $request->integer('empleado_id') : null,
            'anio' => $request->filled('anio') ? $request->integer('anio') : null,
            'mes' => $request->filled('mes') ? $request->integer('mes') : null,
            'programacion' => $programacion !== '' ? $programacion : null,
        ];
    }
}
