<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo «Grupos» (GRUPO / EXTERNO).
 *
 * Clasifica los centros de trabajo y, por extensión, los registros de novedades
 * que los referencian.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commercial_client_groups')) {
            return;
        }

        Schema::create('commercial_client_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $this->seedDefaultGroups();
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_client_groups');
    }

    /**
     * Valores base: un centro de trabajo pertenece a Grupo o es Externo.
     */
    private function seedDefaultGroups(): void
    {
        $now = now();

        foreach ([['name' => 'GRUPO', 'sort_order' => 1], ['name' => 'EXTERNO', 'sort_order' => 2]] as $row) {
            DB::table('commercial_client_groups')->updateOrInsert(
                ['name' => $row['name']],
                [
                    'is_active' => true,
                    'sort_order' => $row['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }
    }
};
