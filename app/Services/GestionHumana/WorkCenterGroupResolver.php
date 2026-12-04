<?php

namespace App\Services\GestionHumana;

use App\Models\PayrollCatalogItem;

/**
 * Resuelve el «Grupo» (GRUPO / EXTERNO) de un centro de trabajo.
 *
 * Fuente de verdad: catálogo `payroll_catalog_items` con `catalog_type = work_center`,
 * donde cada centro tiene asignado su grupo. El cruce es en vivo por nombre porque
 * los reportes de novedades guardan el nombre del centro como texto (`destino`).
 */
final class WorkCenterGroupResolver
{
    /**
     * Mapa nombre de centro (MAYÚSCULAS) → nombre del grupo, para un lote de nombres.
     *
     * Solo consulta los centros que coinciden con los nombres recibidos, así el coste
     * depende de la página visible y no del tamaño del catálogo.
     *
     * @param  iterable<int, string|null>  $nombres
     * @return array<string, string>
     */
    public function groupNamesForWorkCenters(iterable $nombres): array
    {
        $keys = [];
        foreach ($nombres as $nombre) {
            $key = $this->normalize($nombre);
            if ($key !== '') {
                $keys[$key] = true;
            }
        }

        if ($keys === []) {
            return [];
        }

        $normalizedKeys = array_keys($keys);
        $placeholders = implode(',', array_fill(0, count($normalizedKeys), '?'));

        return PayrollCatalogItem::query()
            ->ofType(PayrollCatalogItem::TYPE_WORK_CENTER)
            ->join('commercial_client_groups', 'commercial_client_groups.id', '=', 'payroll_catalog_items.commercial_client_group_id')
            ->whereNotNull('payroll_catalog_items.commercial_client_group_id')
            ->whereRaw('UPPER(TRIM(payroll_catalog_items.name)) IN ('.$placeholders.')', $normalizedKeys)
            ->get(['payroll_catalog_items.name', 'commercial_client_groups.name as group_name'])
            ->reduce(function (array $map, PayrollCatalogItem $item): array {
                $map[$this->normalize($item->name)] = (string) $item->getAttribute('group_name');

                return $map;
            }, []);
    }

    /**
     * Grupo de un solo centro de trabajo (null si no existe o no tiene grupo).
     */
    public function groupNameFor(?string $nombre): ?string
    {
        $key = $this->normalize($nombre);

        if ($key === '') {
            return null;
        }

        return $this->groupNamesForWorkCenters([$nombre])[$key] ?? null;
    }

    /**
     * Subconsulta SQL que devuelve el grupo de la fila, para ordenar server-side
     * por un valor derivado sin duplicar registros ni hidratar todo el catálogo.
     */
    public function groupOrderSubquery(string $rowTable, string $columna = 'destino'): string
    {
        return 'SELECT commercial_client_groups.name'
            .' FROM payroll_catalog_items'
            .' INNER JOIN commercial_client_groups ON commercial_client_groups.id = payroll_catalog_items.commercial_client_group_id'
            ." WHERE payroll_catalog_items.catalog_type = '".PayrollCatalogItem::TYPE_WORK_CENTER."'"
            ." AND UPPER(TRIM(payroll_catalog_items.name)) = UPPER(TRIM({$rowTable}.{$columna}))"
            .' LIMIT 1';
    }

    /**
     * Normaliza el texto para comparar (mayúsculas, sin espacios sobrantes).
     */
    public function normalize(?string $value): string
    {
        return mb_strtoupper(trim((string) $value), 'UTF-8');
    }
}
