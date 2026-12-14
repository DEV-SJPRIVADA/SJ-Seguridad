<?php

namespace App\Services\Nomina;

use App\Models\Nomina\Liquidacion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DataTables server-side del histórico de liquidaciones.
 */
class NominaDatatableService
{
    /**
     * @param  array{empleado_id?: int|string|null, anio?: int|string|null, mes?: int|string|null, programacion?: string|null}  $filters
     */
    public function liquidaciones(Request $request, array $filters, ?NominaVisibility $visibilidad = null): JsonResponse
    {
        $draw = (int) $request->input('draw', 1);
        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 10);

        $base = $this->filteredQuery($filters, $visibilidad);
        $recordsTotal = (clone $base)->count();

        $query = clone $base;
        $this->applySearch($query, $request);
        $recordsFiltered = (clone $query)->count();

        $this->applyOrdering($query, $request);

        if ($length === -1) {
            $query->take(500);
        } else {
            $query->skip($start)->take(max(1, min(100, $length)));
        }

        $rows = $query->get()->map(function (Liquidacion $liquidacion): array {
            return [
                'empleado' => (string) ($liquidacion->empleado?->nombre ?? ''),
                'cedula' => (string) ($liquidacion->empleado?->cedula ?? ''),
                'periodo' => sprintf('%04d-%02d', $liquidacion->anio, $liquidacion->mes),
                'quincena' => 'Q'.$liquidacion->quincena,
                'modo' => (string) $liquidacion->modo_calculo,
                'area' => (string) ($liquidacion->area_key ?? '—'),
                'programacion' => (string) ($liquidacion->programacion_nombre ?? '—'),
                't_dev' => (int) $liquidacion->t_dev,
                'neto' => (int) $liquidacion->neto,
                'calculado' => $liquidacion->calculado_at?->format('Y-m-d H:i') ?? '—',
            ];
        })->values()->all();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    /**
     * @param  array{empleado_id?: int|string|null, anio?: int|string|null, mes?: int|string|null, programacion?: string|null}  $filters
     * @return Builder<Liquidacion>
     */
    public function filteredQuery(array $filters, ?NominaVisibility $visibilidad = null): Builder
    {
        $query = Liquidacion::query()
            ->validaciones()
            ->with('empleado');

        // El histórico hereda el aislamiento por área del usuario.
        if ($visibilidad instanceof NominaVisibility) {
            $visibilidad->liquidaciones($query);
        }

        if (filled($filters['empleado_id'] ?? null)) {
            $query->where('empleado_id', (int) $filters['empleado_id']);
        }

        if (filled($filters['anio'] ?? null)) {
            $query->where('anio', (int) $filters['anio']);
        }

        if (filled($filters['mes'] ?? null)) {
            $query->where('mes', (int) $filters['mes']);
        }

        if (filled($filters['programacion'] ?? null)) {
            $query->where('programacion_nombre', $filters['programacion']);
        }

        return $query;
    }

    /**
     * @param  Builder<Liquidacion>  $query
     */
    private function applySearch(Builder $query, Request $request): void
    {
        $search = trim((string) $request->input('search.value', ''));

        if ($search === '') {
            return;
        }

        $query->where(function (Builder $nested) use ($search): void {
            $like = '%'.$search.'%';

            $nested->whereHas('empleado', function (Builder $empleado) use ($like): void {
                $empleado->where('nombre', 'like', $like)
                    ->orWhere('cedula', 'like', $like);
            })->orWhere('area_key', 'like', $like)
                ->orWhere('programacion_nombre', 'like', $like);
        });
    }

    /**
     * @param  Builder<Liquidacion>  $query
     */
    private function applyOrdering(Builder $query, Request $request): void
    {
        $columns = [
            0 => 'nomina_empleados.nombre',
            1 => 'nomina_empleados.cedula',
            2 => 'nomina_liquidaciones.anio',
            3 => 'nomina_liquidaciones.quincena',
            4 => 'nomina_liquidaciones.modo_calculo',
            5 => 'nomina_liquidaciones.area_key',
            6 => 'nomina_liquidaciones.programacion_nombre',
            7 => 'nomina_liquidaciones.t_dev',
            8 => 'nomina_liquidaciones.neto',
            9 => 'nomina_liquidaciones.calculado_at',
        ];

        $orderColumn = (int) $request->input('order.0.column', 9);
        $direction = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $column = $columns[$orderColumn] ?? 'nomina_liquidaciones.calculado_at';

        if (str_starts_with($column, 'nomina_empleados.')) {
            $query->orderByRaw(sprintf(
                '(select %s from nomina_empleados where nomina_empleados.id = nomina_liquidaciones.empleado_id) %s',
                str_replace('nomina_empleados.', '', $column),
                $direction,
            ));

            return;
        }

        $query->orderBy($column, $direction)->orderBy('nomina_liquidaciones.id', $direction);
    }
}
