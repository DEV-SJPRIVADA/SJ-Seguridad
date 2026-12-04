<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catalogo «Grupos» (GRUPO / EXTERNO) que clasifica los centros de trabajo
 * y alimenta la columna Grupo de Reportes de Novedades.
 */
class CommercialClientGroup extends Model
{
    protected $fillable = ['name', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function workCenters(): HasMany
    {
        return $this->hasMany(PayrollCatalogItem::class, 'commercial_client_group_id');
    }
}
