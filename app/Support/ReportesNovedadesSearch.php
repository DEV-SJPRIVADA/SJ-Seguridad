<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Búsqueda común de las cuatro hojas de Reportes de novedades.
 *
 * Combina dos fuentes:
 * - `q`: filtro GET del panel de filtros (formulario de la página).
 * - `search[value]`: caja de búsqueda propia del DataTable server-side.
 *
 * El DataTable envía su término por POST/GET como `search[value]`; sin este puente
 * el buscador de la tabla no acota nada porque el endpoint solo leía `q`.
 */
final class ReportesNovedadesSearch
{
    /**
     * Columnas de texto sobre las que busca el listado (cédula y nombre).
     *
     * @var list<string>
     */
    public const COLUMNS = ['document_number', 'employee_name'];

    /**
     * Aplica todos los términos activos como filtros encadenados (AND).
     *
     * @param  Builder<*>  $query
     * @param  array{q?: string}  $filters
     */
    public static function apply(Builder $query, array $filters, ?Request $request = null): void
    {
        foreach (self::terms($filters, $request) as $term) {
            $like = '%'.$term.'%';

            $query->where(function (Builder $inner) use ($like): void {
                foreach (self::COLUMNS as $index => $column) {
                    $index === 0
                        ? $inner->where($column, 'like', $like)
                        : $inner->orWhere($column, 'like', $like);
                }
            });
        }
    }

    /**
     * Términos activos sin duplicados: `q` del panel y `search[value]` del DataTable.
     *
     * @param  array{q?: string}  $filters
     * @return list<string>
     */
    public static function terms(array $filters, ?Request $request = null): array
    {
        $terms = [
            trim((string) ($filters['q'] ?? '')),
            trim((string) ($request?->input('search.value') ?? '')),
        ];

        return array_values(array_unique(array_filter($terms, static fn (string $term): bool => $term !== '')));
    }
}
