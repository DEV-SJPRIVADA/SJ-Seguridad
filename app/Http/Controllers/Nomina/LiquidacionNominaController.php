<?php

namespace App\Http\Controllers\Nomina;

use App\Exports\NominaLiquidacionesExport;
use App\Http\Controllers\Controller;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\Liquidacion;
use App\Services\Nomina\NominaDatatableService;
use App\Services\Nomina\NominaVisibility;
use Illuminate\Http\JsonResponse;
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
        );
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
