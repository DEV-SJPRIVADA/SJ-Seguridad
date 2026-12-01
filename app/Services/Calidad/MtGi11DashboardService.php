<?php

namespace App\Services\Calidad;

use App\Models\Calidad\MtGi11Estado;
use App\Models\Calidad\MtGi11Solicitud;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * KPIs y series del dashboard MT-GI-11.
 *
 * Todas las consultas respetan el alcance del usuario (propias o todas),
 * igual que el listado y el export.
 */
final class MtGi11DashboardService
{
    /** Color hex por variante de `status-pill` (mismo mapa que el listado). */
    private const ESTADO_HEX = [
        'success' => '#15803d',
        'warning' => '#ca8a04',
        'danger' => '#be123c',
        'info' => '#0369a1',
        'muted' => '#64748b',
    ];

    /** Abreviaturas de mes para la serie de evolución (sin depender del locale). */
    private const MESES_CORTOS = [
        1 => 'Ene', 2 => 'Feb', 3 => 'Mar', 4 => 'Abr', 5 => 'May', 6 => 'Jun',
        7 => 'Jul', 8 => 'Ago', 9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dic',
    ];

    public function __construct(
        private readonly MtGi11DatatableService $datatable,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function metrics(array $filters, int $userId, bool $viewAll): array
    {
        $query = $this->aggregateQuery($filters, $userId, $viewAll);

        $estados = MtGi11Estado::query()->ordered()->get(['id', 'code', 'name', 'color']);

        // Agregación explícita: solo las columnas del GROUP BY, sin `select *`
        // ni el subquery de withCount (MySQL con only_full_group_by lo rechaza).
        $byEstado = (clone $query)
            ->reorder()
            ->selectRaw('estado_id, COUNT(*) as total')
            ->groupBy('estado_id')
            ->toBase()
            ->pluck('total', 'estado_id');

        $total = (clone $query)->count();
        $gestionadoId = MtGi11Estado::gestionadoId();
        $gestionado = $gestionadoId !== null ? (int) ($byEstado[$gestionadoId] ?? 0) : 0;

        $kpis = [
            'total' => $total,
            'gestionado' => $gestionado,
            // Avance del proceso: GESTIONADO sobre el total del filtro actual.
            'pct_gestionado' => $total > 0 ? round($gestionado * 100 / $total, 1) : 0.0,
            'promedio_dias' => $this->averageDays($query),
        ];

        foreach ($estados as $estado) {
            $kpis['estado_'.$estado->id] = (int) ($byEstado[$estado->id] ?? 0);
        }

        $estadoSeries = $estados->map(fn (MtGi11Estado $estado): array => [
            'label' => (string) $estado->name,
            'total' => (int) ($byEstado[$estado->id] ?? 0),
            'color' => self::ESTADO_HEX[$estado->pillClass()] ?? self::ESTADO_HEX['muted'],
        ]);

        return [
            'kpis' => $kpis,
            'estados' => $estados->map(fn (MtGi11Estado $estado): array => [
                'id' => (int) $estado->id,
                'label' => (string) $estado->name,
                'color' => $estado->pillClass(),
                'hex' => self::ESTADO_HEX[$estado->pillClass()] ?? self::ESTADO_HEX['muted'],
                'total' => (int) ($byEstado[$estado->id] ?? 0),
            ])->all(),
            'proceso' => $this->countsByRelation($query, 'calidad_mt_gi_11_procesos', 'proceso_id'),
            'tipo_documento' => $this->countsByRelation($query, 'calidad_mt_gi_11_tipos_documento', 'tipo_documento_id'),
            'tipo_solicitud' => $this->countsByRelation($query, 'calidad_mt_gi_11_tipos_solicitud', 'tipo_solicitud_id'),
            'cargo_responsable' => $this->countsByRelation($query, 'calidad_mt_gi_11_cargos_responsable', 'cargo_responsable_id'),
            'estado' => [
                'labels' => $estadoSeries->pluck('label')->all(),
                'data' => $estadoSeries->pluck('total')->all(),
                'colors' => $estadoSeries->pluck('color')->all(),
            ],
            'evolucion' => $this->monthlySeries($query),
        ];
    }

    /**
     * Query base para agregaciones: sin eager loads, sin `withCount` y con
     * `select` limpio, de modo que agrupar no viole `only_full_group_by`.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<MtGi11Solicitud>
     */
    private function aggregateQuery(array $filters, int $userId, bool $viewAll): Builder
    {
        $query = MtGi11Solicitud::query()->visibleTo($userId, $viewAll);

        $this->datatable->applyFilters($query, $filters);

        return $query;
    }

    /**
     * Conteo agrupado por nombre de catálogo.
     *
     * @param  Builder<MtGi11Solicitud>  $query
     * @return array{labels: list<string>, data: list<int>}
     */
    private function countsByRelation(Builder $query, string $table, string $foreignKey): array
    {
        $builder = (clone $query)->reorder();
        $builder->getQuery()->columns = null;

        $rows = $builder
            ->leftJoin($table, $table.'.id', '=', 'calidad_mt_gi_11_solicitudes.'.$foreignKey)
            ->selectRaw($table.'.name as label, COUNT(calidad_mt_gi_11_solicitudes.id) as total')
            ->groupBy($table.'.name')
            ->orderByDesc('total')
            ->toBase()
            ->get();

        return [
            'labels' => $rows->pluck('label')->map(fn ($label): string => (string) ($label ?: 'Sin clasificar'))->all(),
            'data' => $rows->pluck('total')->map(fn ($total): int => (int) $total)->all(),
        ];
    }

    /**
     * Días promedio entre la solicitud y su estandarización.
     *
     * Solo cuentan registros con ambas fechas; `null` cuando no hay ninguno.
     *
     * @param  Builder<MtGi11Solicitud>  $query
     */
    private function averageDays(Builder $query): ?int
    {
        $driver = Schema::getConnection()->getDriverName();
        $sql = $driver === 'sqlite'
            ? 'AVG(julianday(calidad_mt_gi_11_solicitudes.fecha_estandarizacion) - julianday(calidad_mt_gi_11_solicitudes.fecha_solicitud))'
            : 'AVG(DATEDIFF(calidad_mt_gi_11_solicitudes.fecha_estandarizacion, calidad_mt_gi_11_solicitudes.fecha_solicitud))';

        $builder = (clone $query)->reorder();
        $builder->getQuery()->columns = null;

        $promedio = $builder
            ->whereNotNull('calidad_mt_gi_11_solicitudes.fecha_solicitud')
            ->whereNotNull('calidad_mt_gi_11_solicitudes.fecha_estandarizacion')
            ->selectRaw($sql.' as promedio')
            ->toBase()
            ->value('promedio');

        return $promedio === null ? null : (int) round((float) $promedio);
    }

    /**
     * Serie de solicitudes por mes: últimos 12 meses (incluye meses en cero).
     *
     * @param  Builder<MtGi11Solicitud>  $query
     * @return array{labels: list<string>, data: list<int>}
     */
    private function monthlySeries(Builder $query): array
    {
        $desde = now()->startOfMonth()->subMonths(11);
        $driver = Schema::getConnection()->getDriverName();

        // Periodo YYYY-MM: cada motor tiene su propia función de formato de fecha.
        $expr = $driver === 'sqlite'
            ? "strftime('%Y-%m', calidad_mt_gi_11_solicitudes.fecha_solicitud)"
            : "DATE_FORMAT(calidad_mt_gi_11_solicitudes.fecha_solicitud, '%Y-%m')";

        $builder = (clone $query)->reorder();
        $builder->getQuery()->columns = null;

        $rows = $builder
            ->whereNotNull('calidad_mt_gi_11_solicitudes.fecha_solicitud')
            ->whereDate('calidad_mt_gi_11_solicitudes.fecha_solicitud', '>=', $desde->toDateString())
            ->selectRaw($expr.' as periodo, COUNT(*) as total')
            ->groupBy('periodo')
            ->toBase()
            ->pluck('total', 'periodo');

        $labels = [];
        $data = [];

        for ($i = 0; $i < 12; $i++) {
            $mes = $desde->copy()->addMonths($i);
            $labels[] = self::MESES_CORTOS[(int) $mes->month].' '.$mes->format('y');
            $data[] = (int) ($rows[$mes->format('Y-m')] ?? 0);
        }

        return ['labels' => $labels, 'data' => $data];
    }
}
