<?php

namespace App\Services\GestionHumana;

use App\Models\CommercialClientGroup;
use App\Models\PayrollCatalogItem;
use Illuminate\Support\Collection;

class EmployeeFichaCatalogService
{
    /**
     * @return array<string, string>
     */
    public function typeLabels(): array
    {
        /** @var array<string, string> $labels */
        $labels = config('employee_ficha.catalog_type_labels', []);

        return $labels;
    }

    /**
     * @return list<string>
     */
    public function typeKeys(): array
    {
        return array_keys($this->typeLabels());
    }

    public function isValidType(string $type): bool
    {
        return array_key_exists($type, $this->typeLabels());
    }

    /**
     * @return array<string, list<array{code: string, name: string}>>
     */
    public function optionsForForms(): array
    {
        $options = [];

        foreach ($this->typeKeys() as $type) {
            $options[$type] = PayrollCatalogItem::query()
                ->ofType($type)
                ->active()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['code', 'name'])
                ->map(fn (PayrollCatalogItem $item): array => ['code' => $item->code, 'name' => $item->name])
                ->all();
        }

        return $options;
    }

    /**
     * Tipos ocultos en UI Catálogos de Ficha (siguen válidos para validación / seed).
     *
     * @return list<string>
     */
    public function adminExcludedTypes(): array
    {
        /** @var list<string> $excluded */
        $excluded = config('employee_ficha.ficha_admin_excluded_catalog_types', []);

        return $excluded;
    }

    /**
     * @return list<array{key: string, label: string, items: Collection<int, PayrollCatalogItem>, columnLabels: array{code: string, name: string}, hasGroup: bool, groupOptions: array<int|string, string>}>
     */
    public function catalogsForAdmin(): array
    {
        $catalogs = [];
        $columnLabels = config('employee_ficha.catalog_column_labels', []);
        $excluded = $this->adminExcludedTypes();
        $groupOptions = null;

        foreach ($this->typeLabels() as $type => $label) {
            if (in_array($type, $excluded, true)) {
                continue;
            }

            // Solo el catálogo de centros de trabajo se clasifica por Grupo.
            $hasGroup = $type === PayrollCatalogItem::TYPE_WORK_CENTER;

            if ($hasGroup) {
                $groupOptions ??= CommercialClientGroup::query()
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->pluck('name', 'id')
                    ->all();
            }

            $catalogs[] = [
                'key' => $type,
                'label' => $label,
                'items' => PayrollCatalogItem::query()
                    ->ofType($type)
                    ->with('group:id,name')
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get(),
                'columnLabels' => $columnLabels[$type] ?? ['code' => 'Codigo', 'name' => 'Nombre'],
                'hasGroup' => $hasGroup,
                'groupOptions' => $hasGroup ? $groupOptions : [],
            ];
        }

        return $catalogs;
    }
}
