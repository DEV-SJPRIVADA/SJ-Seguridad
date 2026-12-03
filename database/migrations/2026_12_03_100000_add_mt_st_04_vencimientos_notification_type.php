<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipo configurable Gestión Humana → digest MT-ST-04 de exámenes VENCERA/VENCIDO.
 * Multi-driver: solo insertOrIgnore sobre la tabla existente (MySQL + SQLite).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_types')) {
            return;
        }

        DB::table('notification_types')->insertOrIgnore([
            'module' => 'gestion_humana',
            'slug' => 'mt_st_04_vencimientos',
            'label' => 'MT-ST-04 — exámenes por vencer o vencidos',
            'description' => 'Correos de Gestión Humana que reciben la tabla de empleados con exámenes psicofísicos o psicosensométricos en estado VENCERA o VENCIDO. Se envía solo cuando cambia el listado de alertas.',
            'sort_order' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('notification_types')) {
            return;
        }

        DB::table('notification_types')
            ->where('module', 'gestion_humana')
            ->where('slug', 'mt_st_04_vencimientos')
            ->delete();
    }
};
