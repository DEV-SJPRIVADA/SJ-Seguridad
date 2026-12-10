<?php

namespace App\Http\Controllers\Nomina;

use App\Exports\NominaLiquidacionesExport;
use App\Http\Controllers\Controller;
use App\Models\Nomina\Empleado;
use App\Services\Nomina\NominaDatatableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LiquidacionNominaController extends Controller
{
    public function index(Request $request): View
    {
        $empleados = Empleado::query()->orderBy('nombre')->get();

        return view('modules.nomina.liquidaciones.index', [
            'empleados' => $empleados,
            'filtros' => [
                'empleado_id' => (int) $request->integer('empleado_id'),
                'anio' => (int) $request->integer('anio'),
                'mes' => (int) $request->integer('mes'),
            ],
            'puedeExportar' => $request->user()?->can('nomina.exportar') ?? false,
        ]);
    }

    public function datatable(Request $request, NominaDatatableService $datatable): JsonResponse
    {
        return $datatable->liquidaciones($request, [
            'empleado_id' => $request->filled('empleado_id') ? $request->integer('empleado_id') : null,
            'anio' => $request->filled('anio') ? $request->integer('anio') : null,
            'mes' => $request->filled('mes') ? $request->integer('mes') : null,
        ]);
    }

    public function export(Request $request, NominaDatatableService $datatable): StreamedResponse
    {
        abort_unless($request->user()?->can('nomina.exportar'), 403);

        $query = $datatable->filteredQuery([
            'empleado_id' => $request->filled('empleado_id') ? $request->integer('empleado_id') : null,
            'anio' => $request->filled('anio') ? $request->integer('anio') : null,
            'mes' => $request->filled('mes') ? $request->integer('mes') : null,
        ]);

        $titulo = 'Liquidaciones de nómina';

        if ($request->filled('anio')) {
            $titulo .= ' · '.$request->integer('anio');

            if ($request->filled('mes')) {
                $titulo .= '-'.str_pad((string) $request->integer('mes'), 2, '0', STR_PAD_LEFT);
            }
        }

        return (new NominaLiquidacionesExport($query, 'nomina_liquidaciones.xlsx', $titulo))->download();
    }
}
