<?php

namespace App\Http\Controllers\Nomina;

use App\Enums\Nomina\ModoCalculo;
use App\Enums\Nomina\TipoUso;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\CalcularNominaRequest;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\TipoNovedad;
use App\Services\Access\NominaAccessService;
use App\Services\Nomina\Dto\ResultadoMes;
use App\Services\Nomina\LiquidadorNomina;
use App\Services\Nomina\NominaAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CalculadoraController extends Controller
{
    public function index(Request $request): View
    {
        return view('modules.nomina.calculadora.index', $this->datosVista($request));
    }

    public function calcular(
        CalcularNominaRequest $request,
        LiquidadorNomina $liquidador,
        NominaAuditService $audit,
    ): View|RedirectResponse {
        $datos = $request->validated();
        $user = $request->user();
        $areaKey = $datos['area_key'] ?? null;

        if ($areaKey !== null && (! $user || ! array_key_exists($areaKey, app(NominaAccessService::class)->allowedAreas($user)))) {
            return back()
                ->withInput()
                ->withErrors(['area_key' => 'No puede registrar validaciones para esa área.']);
        }

        try {
            $resultado = $liquidador->calcular(
                empleadoId: (int) $datos['empleado_id'],
                anio: (int) $datos['anio'],
                mes: (int) $datos['mes'],
                modo: ModoCalculo::from($datos['modo']),
                tipoUso: TipoUso::Validacion,
                areaKey: $areaKey,
                guardar: $request->boolean('guardar'),
                userId: $user?->id,
            );
        } catch (\RuntimeException $exception) {
            return back()
                ->withInput()
                ->withErrors(['calculo' => $exception->getMessage()]);
        }

        $audit->calcular('calcular', [
            'empleado_id' => (int) $datos['empleado_id'],
            'anio' => (int) $datos['anio'],
            'mes' => (int) $datos['mes'],
            'modo' => $datos['modo'],
            'guardar' => $request->boolean('guardar'),
            'neto_total' => $resultado->netoTotal,
        ], $user?->id);

        return view('modules.nomina.calculadora.index', $this->datosVista(
            $request,
            $resultado,
            [
                'empleado_id' => (int) $datos['empleado_id'],
                'anio' => (int) $datos['anio'],
                'mes' => (int) $datos['mes'],
                'modo' => $datos['modo'],
                'tvf_primera' => (int) ($datos['tvf_primera'] ?? 0),
                'tvf_segunda' => (int) ($datos['tvf_segunda'] ?? 0),
                'area_key' => $datos['area_key'] ?? null,
                'guardar' => $request->boolean('guardar'),
            ],
        ));
    }

    /**
     * @param  array<string, mixed>|null  $entrada
     * @return array<string, mixed>
     */
    private function datosVista(Request $request, ?ResultadoMes $resultado = null, ?array $entrada = null): array
    {
        $user = $request->user();
        $acceso = app(NominaAccessService::class);

        $empleados = Empleado::query()
            ->where('activo', true)
            ->orderBy('nombre')
            ->get();

        $seleccionado = $entrada['empleado_id'] ?? (int) $request->integer('empleado_id');
        $seleccionado = $seleccionado ?: ($empleados->first()->id ?? null);

        return [
            'empleados' => $empleados,
            'tiposNovedad' => TipoNovedad::query()->activo()->orderBy('orden')->get(),
            'modoOptions' => ModoCalculo::options(),
            'areas' => $user ? $acceso->allowedAreas($user) : [],
            'resultado' => $resultado,
            'entrada' => $entrada ?? [
                'empleado_id' => $seleccionado,
                'anio' => (int) $request->integer('anio', now()->year),
                'mes' => (int) $request->integer('mes', now()->month),
                'modo' => ModoCalculo::Exacto->value,
                'tvf_primera' => 0,
                'tvf_segunda' => 0,
                'area_key' => null,
                'guardar' => true,
            ],
            'puedeValidar' => $user ? $acceso->canValidate($user) : false,
            'puedeEditarParametros' => $user ? $acceso->canEditParameters($user) : false,
            'puedeExportar' => $user ? $acceso->canExport($user) : false,
        ];
    }
}
