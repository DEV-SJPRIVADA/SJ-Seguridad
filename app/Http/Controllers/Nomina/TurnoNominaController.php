<?php

namespace App\Http\Controllers\Nomina;

use App\Exports\NominaTurnosImportTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nomina\ImportarTurnosNominaRequest;
use App\Http\Requests\Nomina\StoreTurnoNominaRequest;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\Turno;
use App\Services\Nomina\ImportadorTurnosNomina;
use App\Services\Nomina\NominaAuditService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TurnoNominaController extends Controller
{
    public function index(Request $request): View
    {
        $empleados = Empleado::query()->where('activo', true)->orderBy('nombre')->get();

        $empleadoId = (int) $request->integer('empleado_id');
        $empleadoId = $empleadoId ?: ($empleados->first()->id ?? 0);

        $anio = (int) $request->integer('anio', now()->year);
        $mes = (int) $request->integer('mes', now()->month);

        $inicio = CarbonImmutable::create($anio, $mes, 1);
        $fin = $inicio->endOfMonth();

        $turnos = Turno::query()
            ->where('empleado_id', $empleadoId)
            ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->orderBy('fecha')
            ->orderBy('orden')
            ->get()
            ->groupBy(fn (Turno $turno): string => $turno->fecha->toDateString());

        return view('modules.nomina.turnos.index', [
            'empleados' => $empleados,
            'turnos' => $turnos,
            'empleadoId' => $empleadoId,
            'anio' => $anio,
            'mes' => $mes,
            'puedeEditar' => $request->user()?->can('nomina.calcular') ?? false,
        ]);
    }

    public function store(StoreTurnoNominaRequest $request, NominaAuditService $audit): RedirectResponse
    {
        $datos = $request->validated();

        $creados = DB::transaction(function () use ($datos, $request): int {
            Turno::query()
                ->where('empleado_id', $datos['empleado_id'])
                ->whereDate('fecha', $datos['fecha'])
                ->delete();

            $creados = 0;

            foreach ([1 => ['entrada1', 'salida1'], 2 => ['entrada2', 'salida2']] as $orden => $campos) {
                $entrada = (string) ($datos[$campos[0]] ?? '');
                $salida = (string) ($datos[$campos[1]] ?? '');

                if ($entrada === '' || $salida === '') {
                    continue;
                }

                Turno::query()->create([
                    'empleado_id' => $datos['empleado_id'],
                    'fecha' => $datos['fecha'],
                    'orden' => $orden,
                    'entrada' => $entrada,
                    'salida' => $salida,
                    'notas' => $datos['notas'] ?? null,
                    'created_by' => $request->user()?->id,
                    'updated_by' => $request->user()?->id,
                ]);

                $creados++;
            }

            return $creados;
        });

        $audit->registro('turnos', 'guardar', [
            'empleado_id' => (int) $datos['empleado_id'],
            'fecha' => $datos['fecha'],
            'turnos' => $creados,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.turnos.index', [
                'empleado_id' => $datos['empleado_id'],
                'anio' => (int) substr((string) $datos['fecha'], 0, 4),
                'mes' => (int) substr((string) $datos['fecha'], 5, 2),
            ])
            ->with('success', 'Turno(s) guardado(s) para la fecha.');
    }

    public function destroy(Request $request, Turno $turno, NominaAuditService $audit): RedirectResponse
    {
        abort_unless($request->user()?->can('nomina.calcular'), 403);

        $empleadoId = $turno->empleado_id;
        $fecha = $turno->fecha;

        $turno->delete();

        $audit->registro('turnos', 'eliminar', [
            'empleado_id' => $empleadoId,
            'fecha' => $fecha->toDateString(),
            'turno_id' => $turno->id,
        ], $request->user()?->id);

        return redirect()
            ->route('nomina.turnos.index', [
                'empleado_id' => $empleadoId,
                'anio' => $fecha->year,
                'mes' => $fecha->month,
            ])
            ->with('success', 'Turno eliminado.');
    }

    public function plantilla(): StreamedResponse
    {
        return (new NominaTurnosImportTemplateExport)->download();
    }

    public function importar(
        ImportarTurnosNominaRequest $request,
        ImportadorTurnosNomina $importador,
        NominaAuditService $audit,
    ): RedirectResponse {
        $archivo = $request->file('archivo');
        $stats = $importador->importar(
            $archivo->getRealPath(),
            $request->user()?->id,
            $archivo->getClientOriginalExtension(),
        );

        $audit->registro('turnos', 'importar', [
            'dias' => $stats['dias'],
            'turnos' => $stats['turnos'],
            'skipped' => $stats['skipped'],
            'duplicates' => $stats['duplicates'],
            'archivo' => $archivo->getClientOriginalName(),
        ], $request->user()?->id);

        $mensaje = sprintf(
            'Se importaron %d día(s) y %d turno(s).',
            $stats['dias'],
            $stats['turnos'],
        );

        if ($stats['duplicates'] > 0) {
            $mensaje .= sprintf(' %d fila(s) duplicada(s): se conservó la última.', $stats['duplicates']);
        }

        if ($stats['empty_rows'] > 0) {
            $mensaje .= sprintf(' %d fila(s) vacía(s) ignorada(s).', $stats['empty_rows']);
        }

        if ($stats['skipped'] > 0) {
            $mensaje .= sprintf(' %d fila(s) con error.', $stats['skipped']);
        }

        return redirect()
            ->route('nomina.turnos.index', [
                'empleado_id' => (int) $request->integer('empleado_id') ?: null,
                'anio' => (int) $request->integer('anio') ?: null,
                'mes' => (int) $request->integer('mes') ?: null,
            ])
            ->with('success', $mensaje)
            ->with('import_done', true)
            ->with('status', $mensaje)
            ->with('import_failures', array_map(
                static fn (array $failure): array => [
                    'row' => $failure['fila'],
                    'identifier' => '',
                    'reason' => $failure['mensaje'],
                ],
                array_slice($stats['failures'], 0, 50),
            ));
    }
}
