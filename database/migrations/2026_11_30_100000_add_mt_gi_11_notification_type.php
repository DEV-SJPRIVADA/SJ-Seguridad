<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_types')) {
            return;
        }

        $exists = DB::table('notification_types')
            ->where('module', 'calidad')
            ->where('slug', 'mt_gi_11_solicitud_creada')
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('notification_types')->insert([
            'module' => 'calidad',
            'slug' => 'mt_gi_11_solicitud_creada',
            'label' => 'Nueva solicitud de estandarización (MT-GI-11)',
            'description' => 'Correos de Calidad avisados cuando cualquier usuario registra una solicitud de estandarización de documento, sin importar el tipo de solicitud.',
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
            ->where('module', 'calidad')
            ->where('slug', 'mt_gi_11_solicitud_creada')
            ->delete();
    }
};
