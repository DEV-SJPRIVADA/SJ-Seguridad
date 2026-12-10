<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\StoreFestivoNominaRequest;
use App\Http\Requests\Nomina\StoreParametroNominaRequest;
use App\Models\Nomina\Festivo;
use App\Models\Nomina\Parametro;
use App\Models\Nomina\TipoNovedad;
use App\Services\Nomina\NominaAuditService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ParametroNominaController extends Controller
{
    public function index(Request $request): View
    {
        return view('modules.nomina.parametros.index', [
            'parametros' => Parametro::query()->orderByDesc('vigente_desde')->get(),
            'festivos' => Festivo::query()->orderByDesc('fecha')->get(),
            'tiposNovedad' => TipoNovedad::query()->orderBy('orden')->get(),
            'puedeEditar' => $request->user()?->can('nomina.parametros') ?? false,
        ]);
    }

    public function store(StoreParametroNominaRequest $request, NominaAuditService $audit): RedirectResponse
    {
        $datos = $request->validated();

        $vigenteDesde = CarbonImmutable::parse($datos['vigente_desde'])->startOfDay();

        $anterior = Parametro::query()
            ->whereNull('vigente_hasta')
            ->orderByDesc('vigente_desde')
            ->first();

        $anteriorId = $anterior?->id;

        if ($anterior instanceof Parametro && $anterior->vigente_desde->lessThan($vigenteDesde)) {
            $anterior->update([
                'vigente_hasta' => $vigenteDesde->subDay()->toDateString(),
                'updated_by' => $request->user()?->id,
            ]);
        }

        $parametro = Parametro::query()->create([
            ...$datos,
            'tvf_constitutivo_salario' => $request->boolean('tvf_constitutivo_salario'),
            'redondeo_modo' => 'peso',
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]);

        $audit->parametros('crear', [
            'parametro_id' => $parametro->id,
            'vigente_desde' => $datos['vigente_desde'],
            'cerrado_parametro_id' => $anteriorId,
            'smmlv' => (int) $datos['smmlv'],
            'auxilio_transporte' => (int) $datos['auxilio_transporte'],
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.parametros.index')
            ->with('success', 'Nueva vigencia de parámetros registrada.');
    }

    public function storeFestivo(StoreFestivoNominaRequest $request, NominaAuditService $audit): RedirectResponse
    {
        $datos = $request->validated();

        $festivo = Festivo::query()->create([
            'fecha' => $datos['fecha'],
            'anio' => (int) substr((string) $datos['fecha'], 0, 4),
            'nombre' => mb_strtoupper(trim($datos['nombre']), 'UTF-8'),
            'es_generado' => false,
        ]);

        $audit->parametros('festivo_crear', [
            'festivo_id' => $festivo->id,
            'fecha' => $datos['fecha'],
            'nombre' => $festivo->nombre,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.parametros.index')
            ->with('success', 'Festivo registrado.');
    }

    public function destroyFestivo(Request $request, Festivo $festivo, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.parametros'), 403);

        $festivoId = $festivo->id;
        $fecha = $festivo->fecha->toDateString();
        $nombre = $festivo->nombre;

        $festivo->delete();

        $audit->parametros('festivo_eliminar', [
            'festivo_id' => $festivoId,
            'fecha' => $fecha,
            'nombre' => $nombre,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.parametros.index')
            ->with('success', 'Festivo eliminado.');
    }
}
