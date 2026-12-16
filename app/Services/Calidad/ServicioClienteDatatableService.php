<?php

namespace App\Services\Calidad;

use App\Models\ServicioClienteCaso;
use App\Support\DisplayDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ServicioClienteDatatableService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<ServicioClienteCaso>
     */
    public function filteredQuery(array $filters, bool $ordered = true): Builder
    {
        $query = ServicioClienteCaso::query()->with([
            'tipologia:id,name',
            'fuente:id,name',
            'categoria:id,name',
            'proceso:id,name',
            'ciudad:id,name',
        ])->withCount('observaciones');

        if ($ordered) {
            $query->orderByDesc('consecutivo');
        }

        $this->applyFilters($query, $filters);

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    public function filtersFromRequest(Request $request): array
    {
        return [
            'tipo_cliente' => $request->string('tipo_cliente')->toString(),
            'tipologia_id' => $request->string('tipologia_id')->toString(),
            'fuente_id' => $request->string('fuente_id')->toString(),
            'proceso_id' => $request->string('proceso_id')->toString(),
            'responsable' => $request->string('responsable')->toString(),
            'eficacia' => $request->string('eficacia')->toString(),
            'recepcion_desde' => $request->string('recepcion_desde')->toString(),
            'recepcion_hasta' => $request->string('recepcion_hasta')->toString(),
            'verificacion_desde' => $request->string('verificacion_desde')->toString(),
            'verificacion_hasta' => $request->string('verificacion_hasta')->toString(),
            'plazo_desde' => $request->string('plazo_desde')->toString(),
            'plazo_hasta' => $request->string('plazo_hasta')->toString(),
            'recurrencia' => $request->string('recurrencia')->toString() ?: 'mes',
            'vencidos' => $request->string('vencidos')->toString() === '1' ? '1' : '',
        ];
    }

    /**
     * Listado FO-GI-22: sin eficacia en la URL se asume En proceso. «todos» no filtra.
     *
     * @return array<string, mixed>
     */
    public function listFiltersFromRequest(Request $request): array
    {
        $filters = $this->filtersFromRequest($request);
        if (($filters['eficacia'] ?? '') === '') {
            $filters['eficacia'] = ServicioClienteCaso::EFICACIA_EN_PROCESO;
        }

        return $filters;
    }

    /**
     * Dashboard: la carga inicial (URL sin fechas de recepción) arranca con el mes en curso.
     * Si el formulario se envía con las fechas vacías, se entiende que se quiere ver todo el histórico.
     *
     * @return array<string, mixed>
     */
    public function dashboardFiltersFromRequest(Request $request): array
    {
        $filters = $this->filtersFromRequest($request);

        if (! $request->has('recepcion_desde') && ! $request->has('recepcion_hasta')) {
            $filters['recepcion_desde'] = now()->startOfMonth()->toDateString();
            $filters['recepcion_hasta'] = now()->endOfMonth()->toDateString();
        }

        return $filters;
    }

    /**
     * @param  Builder<ServicioClienteCaso>  $query
     * @param  array<string, mixed>  $filters
     */
    public function applyFilters(Builder $query, array $filters): void
    {
        $tipo = (string) ($filters['tipo_cliente'] ?? '');
        // El filtro acepta cualquier tipo vigente en la configuración (interno, usuario, externo).
        if (array_key_exists($tipo, config('servicio_cliente.tipos_cliente', []))) {
            $query->where('tipo_cliente', $tipo);
        }

        foreach ([
            'tipologia_id' => 'tipologia_id',
            'fuente_id' => 'fuente_id',
            'proceso_id' => 'proceso_id',
        ] as $key => $column) {
            $value = $filters[$key] ?? '';
            if ($value !== null && $value !== '') {
                $query->where($column, (int) $value);
            }
        }

        // Responsable es texto libre: el filtro busca coincidencias parciales.
        $responsable = trim((string) ($filters['responsable'] ?? ''));
        if ($responsable !== '') {
            $query->where('responsable', 'like', '%'.$responsable.'%');
        }

        $eficacia = (string) ($filters['eficacia'] ?? '');
        if ($eficacia !== 'todos' && array_key_exists($eficacia, config('servicio_cliente.eficacia', []))) {
            $query->where('eficacia', $eficacia);
        }

        if (($filters['vencidos'] ?? '') === '1') {
            $query->where('eficacia', '!=', ServicioClienteCaso::EFICACIA_CERRADO)
                ->whereDate('fecha_plazo_respuesta', '<', now()->toDateString());
        }

        $this->applyDateRange($query, 'fecha_recepcion', $filters['recepcion_desde'] ?? '', $filters['recepcion_hasta'] ?? '');
        $this->applyDateRange($query, 'fecha_verificacion', $filters['verificacion_desde'] ?? '', $filters['verificacion_hasta'] ?? '');
        $this->applyDateRange($query, 'fecha_plazo_respuesta', $filters['plazo_desde'] ?? '', $filters['plazo_hasta'] ?? '');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function respond(Request $request, array $filters, bool $canEdit, bool $canDelete = false): JsonResponse
    {
        $draw = (int) $request->input('draw', 1);
        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 25);

        $baseQuery = $this->filteredQuery($filters, ordered: false);
        $recordsTotal = (clone $baseQuery)->count();

        $query = clone $baseQuery;
        $this->applyDatatableSearch($query, $request);
        $recordsFiltered = (clone $query)->count();
        $this->applyOrdering($query, $request);

        if ($length !== -1) {
            $query->skip($start)->take(max(1, min(100, $length)));
        }

        $data = $query->get()->map(fn (ServicioClienteCaso $caso): array => $this->formatRow($caso, $canEdit, $canDelete))->all();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ]);
    }

    /**
     * @param  Builder<ServicioClienteCaso>  $query
     */
    private function applyDateRange(Builder $query, string $column, mixed $from, mixed $until): void
    {
        $from = trim((string) $from);
        $until = trim((string) $until);

        if ($from !== '') {
            $query->whereDate($column, '>=', $from);
        }

        if ($until !== '') {
            $query->whereDate($column, '<=', $until);
        }
    }

    /**
     * @param  Builder<ServicioClienteCaso>  $query
     */
    private function applyDatatableSearch(Builder $query, Request $request): void
    {
        $search = trim($request->string('search.value')->toString());

        if ($search === '') {
            return;
        }

        $like = '%'.$search.'%';

        $query->where(function (Builder $inner) use ($like, $search): void {
            $inner->where('cliente_nombre', 'like', $like)
                ->orWhere('descripcion', 'like', $like)
                ->orWhere('correccion', 'like', $like)
                ->orWhere('accion_realizar', 'like', $like)
                ->orWhere('responsable', 'like', $like)
                ->orWhere('eficacia', 'like', $like);

            if (ctype_digit($search)) {
                $inner->orWhere('consecutivo', (int) $search);
            }

            $inner->orWhereHas('tipologia', fn (Builder $rel) => $rel->where('name', 'like', $like))
                ->orWhereHas('fuente', fn (Builder $rel) => $rel->where('name', 'like', $like))
                ->orWhereHas('categoria', fn (Builder $rel) => $rel->where('name', 'like', $like))
                ->orWhereHas('proceso', fn (Builder $rel) => $rel->where('name', 'like', $like))
                ->orWhereHas('ciudad', fn (Builder $rel) => $rel->where('name', 'like', $like))
                ->orWhereHas('observaciones', fn (Builder $rel) => $rel->where('texto', 'like', $like));
        });
    }

    /**
     * @param  Builder<ServicioClienteCaso>  $query
     */
    private function applyOrdering(Builder $query, Request $request): void
    {
        if (! $request->has('order.0.column')) {
            $query->orderByDesc('consecutivo');

            return;
        }

        $columnIndex = (int) $request->input('order.0.column', 0);
        $direction = $request->input('order.0.dir', 'desc') === 'asc' ? 'asc' : 'desc';

        match ($columnIndex) {
            0 => $query->orderBy('consecutivo', $direction),
            1 => $query->orderBy('fecha_recepcion', $direction),
            2 => $query->orderBy('tipo_cliente', $direction),
            5 => $query->orderBy('cliente_nombre', $direction),
            11 => $query->orderBy('responsable', $direction),
            12 => $query->orderBy('fecha_ejecucion', $direction),
            13 => $query->orderBy('fecha_verificacion', $direction),
            14 => $query->orderBy('fecha_plazo_respuesta', $direction),
            15 => $query->orderBy('dias_habiles', $direction),
            // Ordena por el nombre del catálogo, no por el id.
            16 => $query->orderByRaw(
                '(select name from servicio_cliente_procesos where servicio_cliente_procesos.id = servicio_cliente_casos.proceso_id) '.$direction
            ),
            18 => $query->orderBy('eficacia', $direction),
            default => $query->orderByDesc('consecutivo'),
        };
    }

    /**
     * @return list<string>
     */
    private function formatRow(ServicioClienteCaso $caso, bool $canEdit, bool $canDelete = false): array
    {
        $showUrl = route('calidad.servicio-cliente.fo-gi-22.show', $caso);

        $cells = [
            e((string) $caso->consecutivo),
            e(DisplayDate::date($caso->fecha_recepcion)),
            e($caso->tipoClienteLabel()),
            e((string) ($caso->tipologia?->name ?: '—')),
            e((string) ($caso->fuente?->name ?: '—')),
            e((string) $caso->cliente_nombre),
            e((string) ($caso->ciudad?->name ?: '—')),
            e($this->clip($caso->descripcion)),
            e((string) ($caso->categoria?->name ?: '—')),
            e($this->clip($caso->correccion)),
            e($this->clip($caso->accion_realizar)),
            e((string) ($caso->responsable ?: '—')),
            e(DisplayDate::date($caso->fecha_ejecucion)),
            e(DisplayDate::date($caso->fecha_verificacion)),
            e(DisplayDate::date($caso->fecha_plazo_respuesta)),
            e($caso->dias_habiles !== null ? (string) $caso->dias_habiles : '—'),
            e($this->clip((string) ($caso->proceso?->name ?? ''))),
            e((string) $caso->observaciones_count),
            e($caso->eficaciaLabel()),
        ];

        $cells[] = $this->formatActionsCell($caso, $showUrl, $canEdit, $canDelete);

        return $cells;
    }

    private function clip(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '—';
        }

        return mb_strlen($value) > 80 ? mb_substr($value, 0, 77).'…' : $value;
    }

    private function formatActionsCell(ServicioClienteCaso $caso, string $showUrl, bool $canEdit, bool $canDelete = false): string
    {
        $openLabel = $canEdit ? 'Editar' : 'Consultar';
        $icon = $canEdit
            ? '<path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/>'
            : '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>';

        $html = '<div class="table-actions">'.
            '<a href="'.e($showUrl).'" class="cursos-catalogo-page__icon-btn" title="'.e($openLabel).'" aria-label="'.e($openLabel).'">'.
            '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$icon.'</svg>'.
            '</a>';

        // La papelera depende del permiso de eliminar, no del de editar.
        if ($canDelete) {
            $html .= '<button type="button" class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger js-fo-gi-22-delete" '.
                'data-delete-url="'.e(route('calidad.servicio-cliente.fo-gi-22.destroy', $caso)).'" '.
                'data-delete-label="'.e('N° '.$caso->consecutivo).'" title="Eliminar" aria-label="Eliminar">'.
                '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.
                '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>'.
                '</button>';
        }

        return $html.'</div>';
    }
}
