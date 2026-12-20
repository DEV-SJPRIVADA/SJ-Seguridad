<?php

namespace App\Http\Controllers\Nomina;

use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\StoreFestivoNominaRequest;
use App\Http\Requests\Nomina\StoreParametroNominaRequest;
use App\Http\Requests\Nomina\TipoNovedadNominaRequest;
use App\Http\Requests\Nomina\UpdateParametroNominaRequest;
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
    /**
     * Campos de una vigencia que viajan en el modal de edición.
     *
     * @var list<string>
     */
    private const CAMPOS_VIGENCIA = [
        'vigente_desde',
        'vigente_hasta',
        'smmlv',
        'auxilio_transporte',
        'dias_base_quincena',
        'horas_base_semana_1',
        'horas_base_semana_2',
        'horas_base_semana_3',
        'horas_base_semana_4',
        'horas_base_dia_suelto',
        'divisor_horas',
        'divisor_dias',
        'nocturno_inicio',
        'nocturno_fin',
        'pct_rn',
        'pct_rfd',
        'pct_rfn',
        'pct_hed',
        'pct_hen',
        'pct_hefd',
        'pct_hefn',
        'pct_salud',
        'pct_pension',
        'ibc_piso_smmlv',
        'ibc_tope_smmlv',
        'tvf_constitutivo_salario',
        'notas',
    ];

    public function index(Request $request): View
    {
        return view('modules.nomina.parametros.index', [
            'parametros' => Parametro::query()->orderByDesc('vigente_desde')->get(),
            'festivos' => Festivo::query()->orderByDesc('fecha')->get(),
            'tiposNovedad' => TipoNovedad::query()->orderBy('orden')->get(),
            'puedeEditar' => $request->user()?->can('nomina.parametros') ?? false,
            // Error al guardar una edición: la vista reabre el modal con lo digitado.
            'edicion' => $this->edicionDesdeOld($request),
        ]);
    }

    /**
     * Reconstruye la vigencia en edición a partir del `old()` de la sesión.
     *
     * Solo aplica cuando el formulario del modal falló la validación; en un
     * acceso normal devuelve null y la vista no abre el modal.
     *
     * @return array<string, mixed>|null
     */
    private function edicionDesdeOld(Request $request): ?array
    {
        $old = (array) $request->session()->getOldInput();

        if (($old['formulario'] ?? null) !== 'editar' || ! isset($old['parametro_id'])) {
            return null;
        }

        $edicion = ['id' => (int) $old['parametro_id']];

        foreach (self::CAMPOS_VIGENCIA as $campo) {
            if (array_key_exists($campo, $old)) {
                $edicion[$campo] = $old[$campo];
            }
        }

        $edicion['tvf_constitutivo_salario'] = (bool) ($old['tvf_constitutivo_salario'] ?? false);

        return $edicion;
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

    /**
     * Actualiza una vigencia ya registrada.
     *
     * Corrige valores o la fecha de una fila existente. Las liquidaciones
     * guardadas conservan su snapshot de parámetros, así que no se alteran.
     */
    public function update(
        UpdateParametroNominaRequest $request,
        Parametro $parametro,
        NominaAuditService $audit,
    ): RedirectResponse {
        $datos = $request->validated();
        $campos = array_keys($request->rules());
        $antes = $parametro->only($campos);

        $parametro->update([
            ...$datos,
            'tvf_constitutivo_salario' => $request->boolean('tvf_constitutivo_salario'),
            'updated_by' => $request->user()?->id,
        ]);

        $audit->parametros('actualizar', [
            'parametro_id' => $parametro->id,
            'vigente_desde' => $parametro->vigente_desde?->toDateString(),
            'antes' => $antes,
            'despues' => $parametro->only($campos),
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.parametros.index')
            ->with('success', 'Vigencia de parámetros actualizada.');
    }

    /**
     * Elimina una vigencia registrada por error.
     *
     * El histórico de liquidaciones guarda su propio snapshot de parámetros,
     * de modo que borrar una vigencia no altera cálculos ya validados.
     */
    public function destroy(Request $request, Parametro $parametro, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.parametros'), 403);

        $resumen = [
            'parametro_id' => $parametro->id,
            'vigente_desde' => $parametro->vigente_desde?->toDateString(),
            'vigente_hasta' => $parametro->vigente_hasta?->toDateString(),
            'smmlv' => (int) $parametro->smmlv,
            'auxilio_transporte' => (int) $parametro->auxilio_transporte,
        ];

        $parametro->delete();

        $audit->parametros('eliminar', $resumen, $request->user()?->id);

        return redirect()
            ->route('nomina.parametros.index')
            ->with('success', sprintf('Vigencia desde %s eliminada.', $resumen['vigente_desde'] ?? '—'));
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

    /**
     * Crea un tipo de novedad con sus banderas de efecto.
     */
    public function storeTipo(TipoNovedadNominaRequest $request, NominaAuditService $audit): RedirectResponse
    {
        $datos = $request->validated();
        $datos['orden'] = (int) ($datos['orden'] ?? 0);

        $tipo = TipoNovedad::query()->create($datos);

        $audit->parametros('tipo_crear', [
            'tipo_novedad_id' => $tipo->id,
            'codigo' => $tipo->codigo,
            'descuenta_auxilio' => $tipo->descuenta_auxilio,
            'afecta_salario' => $tipo->afecta_salario,
            'afecta_base_horas' => $tipo->afecta_base_horas,
            'activo' => $tipo->activo,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.parametros.index')
            ->with('success', 'Tipo de novedad creado.');
    }

    /**
     * Actualiza un tipo de novedad.
     *
     * Las novedades ya registradas guardan una copia de las banderas, así que
     * este cambio solo aplica a novedades nuevas.
     */
    public function updateTipo(
        TipoNovedadNominaRequest $request,
        TipoNovedad $tipo,
        NominaAuditService $audit,
    ): RedirectResponse {
        $datos = $request->validated();
        $datos['orden'] = (int) ($datos['orden'] ?? $tipo->orden);

        $campos = ['codigo', 'nombre', 'descuenta_auxilio', 'afecta_salario', 'afecta_base_horas', 'activo', 'orden'];
        $antes = $tipo->only($campos);

        $tipo->update($datos);

        $audit->parametros('tipo_actualizar', [
            'tipo_novedad_id' => $tipo->id,
            'codigo' => $tipo->codigo,
            'antes' => $antes,
            'despues' => $tipo->only($campos),
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.parametros.index')
            ->with('success', 'Tipo de novedad actualizado. Las novedades ya registradas conservan sus banderas.');
    }
}
