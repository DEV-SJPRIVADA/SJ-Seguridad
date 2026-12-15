<?php

namespace App\Services\Nomina;

use App\Models\Nomina\Novedad;
use App\Support\DisplayDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DataTables server-side del listado de novedades.
 *
 * El listado es solo de consulta: los filtros llegan por querystring desde la
 * vista y la captura de novedades vive en Turnos. Cuando el usuario puede
 * capturar turnos (`nomina.calcular`) cada fila trae la acción de eliminar,
 * que sirve para corregir un registro mal digitado.
 */
class NovedadNominaDatatableService
{
    /**
     * @param  array{empleado_id?: int|null, tipo_novedad_id?: int|null, desde?: string|null, hasta?: string|null}  $filters
     */
    public function novedades(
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

        // Sin «Todos» real: el tope duro protege la respuesta JSON.
        if ($length === -1) {
            $query->take(500);
        } else {
            $query->skip($start)->take(max(1, min(100, $length)));
        }

        $rows = $query->get()->map(fn (Novedad $novedad): array => [
            // Los textos se escapan: DataTables inyecta el valor como HTML.
            'empleado' => e((string) ($novedad->empleado?->nombre ?? '')),
            'cedula' => e((string) ($novedad->empleado?->cedula ?? '')),
            'fecha' => DisplayDate::date($novedad->fecha),
            'tipo' => e((string) ($novedad->tipoNovedad?->nombre ?? '—')),
            'descuenta_auxilio' => $novedad->descuenta_auxilio ? 'Sí' : 'No',
            'efectos' => $this->efectos($novedad),
            'notas' => filled($novedad->notas) ? e((string) $novedad->notas) : $this->vacio(),
            'acciones' => $this->acciones($novedad, $puedeEliminar),
        ])->values()->all();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    /**
     * @param  array{empleado_id?: int|null, tipo_novedad_id?: int|null, desde?: string|null, hasta?: string|null}  $filters
     * @return Builder<Novedad>
     */
    public function filteredQuery(array $filters, ?NominaVisibility $visibilidad = null): Builder
    {
        $query = Novedad::query()
            ->with(['empleado:id,cedula,nombre', 'tipoNovedad:id,nombre,codigo']);

        // El listado hereda el aislamiento por área del usuario.
        if ($visibilidad instanceof NominaVisibility) {
            $visibilidad->porEmpleado($query);
        }

        if (filled($filters['empleado_id'] ?? null)) {
            $query->where('empleado_id', (int) $filters['empleado_id']);
        }

        if (filled($filters['tipo_novedad_id'] ?? null)) {
            $query->where('tipo_novedad_id', (int) $filters['tipo_novedad_id']);
        }

        if (filled($filters['desde'] ?? null)) {
            $query->whereDate('fecha', '>=', (string) $filters['desde']);
        }

        if (filled($filters['hasta'] ?? null)) {
            $query->whereDate('fecha', '<=', (string) $filters['hasta']);
        }

        return $query;
    }

    /**
     * @param  Builder<Novedad>  $query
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
            })->orWhereHas('tipoNovedad', function (Builder $tipo) use ($like): void {
                $tipo->where('nombre', 'like', $like)
                    ->orWhere('codigo', 'like', $like);
            })->orWhere('notas', 'like', $like);
        });
    }

    /**
     * @param  Builder<Novedad>  $query
     */
    private function applyOrdering(Builder $query, Request $request): void
    {
        $columns = [
            0 => 'nomina_empleados.nombre',
            1 => 'nomina_empleados.cedula',
            2 => 'nomina_novedades.fecha',
            3 => 'nomina_tipos_novedad.nombre',
            4 => 'nomina_novedades.descuenta_auxilio',
            5 => null,
            6 => 'nomina_novedades.notas',
            7 => null,
        ];

        $orderColumn = (int) $request->input('order.0.column', 2);
        $direction = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $column = $columns[$orderColumn] ?? 'nomina_novedades.fecha';

        // Columnas calculadas o de acción: se ordena por fecha.
        if ($column === null) {
            $query->orderBy('nomina_novedades.fecha', $direction)
                ->orderBy('nomina_novedades.id', $direction);

            return;
        }

        // Columnas de catálogo: subconsulta para no depender de un join.
        if (str_starts_with($column, 'nomina_empleados.')) {
            $query->orderByRaw(sprintf(
                '(select %s from nomina_empleados where nomina_empleados.id = nomina_novedades.empleado_id) %s',
                str_replace('nomina_empleados.', '', $column),
                $direction,
            ))->orderBy('nomina_novedades.id', $direction);

            return;
        }

        if (str_starts_with($column, 'nomina_tipos_novedad.')) {
            $query->orderByRaw(sprintf(
                '(select %s from nomina_tipos_novedad where nomina_tipos_novedad.id = nomina_novedades.tipo_novedad_id) %s',
                str_replace('nomina_tipos_novedad.', '', $column),
                $direction,
            ))->orderBy('nomina_novedades.id', $direction);

            return;
        }

        $query->orderBy($column, $direction)->orderBy('nomina_novedades.id', $direction);
    }

    /**
     * Banderas copiadas del tipo al registrar la novedad, como pills.
     */
    private function efectos(Novedad $novedad): string
    {
        $etiquetas = [];

        if ($novedad->afecta_salario) {
            $etiquetas[] = '<span class="nomina-novedades-page__efecto nomina-novedades-page__efecto--salario">Salario</span>';
        }

        if ($novedad->afecta_base_horas) {
            $etiquetas[] = '<span class="nomina-novedades-page__efecto nomina-novedades-page__efecto--horas">Base de horas</span>';
        }

        return $etiquetas === [] ? $this->vacio() : implode(' ', $etiquetas);
    }

    private function acciones(Novedad $novedad, bool $puedeEliminar): string
    {
        if (! $puedeEliminar) {
            return $this->vacio();
        }

        return sprintf(
            '<form method="POST" action="%s" class="cursos-catalogo-page__delete-form js-confirm-delete" '.
            'data-confirm-title="%s" data-confirm-message="%s">'.
            '%s<input type="hidden" name="_method" value="DELETE">'.
            '<button type="submit" class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger" '.
            'title="Eliminar novedad" aria-label="Eliminar novedad">%s</button></form>',
            e(route('nomina.novedades.destroy', $novedad)),
            e('Eliminar novedad'),
            e(sprintf(
                'Se eliminará la novedad «%s» del %s. Esta acción no se puede deshacer.',
                $novedad->tipoNovedad?->nombre ?? 'sin tipo',
                DisplayDate::date($novedad->fecha),
            )),
            $this->csrfField(),
            $this->trashSvg(),
        );
    }

    private function vacio(): string
    {
        return '<span class="nomina-novedades-page__vacio">—</span>';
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
}
