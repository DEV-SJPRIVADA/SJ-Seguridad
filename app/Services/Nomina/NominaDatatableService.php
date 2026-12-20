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
    public function liquidaciones(
        Request $request,
        array $filters,
        ?NominaVisibility $visibilidad = null,
        bool $puedeEliminar = false,
    ): JsonResponse {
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

        $rows = $query->get()->map(function (Liquidacion $liquidacion) use ($puedeEliminar): array {
            return [
                // Textos escapados: DataTables inyecta el valor como HTML.
                'empleado' => e((string) ($liquidacion->empleado?->nombre ?? '')),
                'cedula' => e((string) ($liquidacion->empleado?->cedula ?? '')),
                'periodo' => sprintf('%04d-%02d', $liquidacion->anio, $liquidacion->mes),
                'quincena' => 'Q'.$liquidacion->quincena,
                'modo' => (string) $liquidacion->modo_calculo,
                'area' => e((string) ($liquidacion->area_key ?? '—')),
                'programacion' => e((string) ($liquidacion->programacion_nombre ?? '—')),
                't_dev' => (int) $liquidacion->t_dev,
                'neto' => (int) $liquidacion->neto,
                'calculado' => $liquidacion->calculado_at?->format('Y-m-d H:i') ?? '—',
                'acciones' => $this->acciones($liquidacion, $puedeEliminar),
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
     * Columna Acciones: ver el detalle y, con `nomina.calcular`, eliminarlo.
     *
     * Ambos botones conviven en la misma celda; el de eliminar usa el modal
     * corporativo `.js-confirm-delete` igual que Novedades y Turnos.
     */
    private function acciones(Liquidacion $liquidacion, bool $puedeEliminar): string
    {
        $botones = $this->botonDetalle($liquidacion);

        if ($puedeEliminar) {
            $botones .= ' '.$this->botonEliminar($liquidacion);
        }

        // Contenedor flex: alinea ver detalle y eliminar en la misma celda.
        return '<div class="nomina-page__row-actions">'.$botones.'</div>';
    }

    /**
     * Botón de la columna Acciones: abre el detalle de la quincena en un modal.
     */
    private function botonDetalle(Liquidacion $liquidacion): string
    {
        return sprintf(
            '<button type="button" class="cursos-catalogo-page__icon-btn js-nomina-liquidacion-detalle" '.
            'data-detalle-url="%s" title="Ver detalle" aria-label="Ver detalle de la liquidación">%s</button>',
            // URL relativa: el fetch corre en el mismo origen aunque APP_URL
            // no coincida con el host desde el que se abre la aplicación.
            e(route('nomina.liquidaciones.show', $liquidacion, absolute: false)),
            $this->eyeSvg(),
        );
    }

    /**
     * Botón de la columna Acciones: elimina la quincena del histórico.
     */
    private function botonEliminar(Liquidacion $liquidacion): string
    {
        return sprintf(
            '<form method="POST" action="%s" class="cursos-catalogo-page__delete-form js-confirm-delete" '.
            'data-confirm-title="%s" data-confirm-message="%s">'.
            '%s<input type="hidden" name="_method" value="DELETE">'.
            '<button type="submit" class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger" '.
            'title="Eliminar liquidación" aria-label="Eliminar liquidación del histórico">%s</button></form>',
            e(route('nomina.liquidaciones.destroy', $liquidacion)),
            e('Eliminar liquidación'),
            e(sprintf(
                'Se eliminará la liquidación de %s del periodo %04d-%02d · Q%d. '
                .'Esta acción no se puede deshacer; el cálculo se puede volver a generar desde la calculadora.',
                (string) ($liquidacion->empleado?->nombre ?? 'empleado'),
                $liquidacion->anio,
                $liquidacion->mes,
                $liquidacion->quincena,
            )),
            $this->csrfField(),
            $this->trashSvg(),
        );
    }

    private function csrfField(): string
    {
        return sprintf(
            '<input type="hidden" name="_token" value="%s" autocomplete="off">',
            e(csrf_token()),
        );
    }

    private function trashSvg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" '
            .'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            .'<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/>'
            .'<path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>';
    }

    private function eyeSvg(): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" '
            .'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            .'<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/>'
            .'<circle cx="12" cy="12" r="3"/></svg>';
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
