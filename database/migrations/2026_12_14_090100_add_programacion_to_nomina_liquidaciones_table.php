<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Snapshot de la programación en cada liquidación guardada.
 *
 * `programacion_nombre` conserva el nombre con el que se liquidó aunque luego
 * la programación se renombre o se elimine; `programacion_id` queda solo como
 * trazabilidad.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nomina_liquidaciones')) {
            return;
        }

        if (! Schema::hasColumn('nomina_liquidaciones', 'programacion_id')) {
            Schema::table('nomina_liquidaciones', function (Blueprint $table): void {
                $table->unsignedBigInteger('programacion_id')->nullable()->after('area_key');
                $table->index('programacion_id');
            });
        }

        if (! Schema::hasColumn('nomina_liquidaciones', 'programacion_nombre')) {
            Schema::table('nomina_liquidaciones', function (Blueprint $table): void {
                $table->string('programacion_nombre', 80)->nullable()->after('programacion_id');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('nomina_liquidaciones')) {
            return;
        }

        if (Schema::hasColumn('nomina_liquidaciones', 'programacion_nombre')) {
            Schema::table('nomina_liquidaciones', function (Blueprint $table): void {
                $table->dropColumn('programacion_nombre');
            });
        }

        if (Schema::hasColumn('nomina_liquidaciones', 'programacion_id')) {
            Schema::table('nomina_liquidaciones', function (Blueprint $table): void {
                $table->dropIndex(['programacion_id']);
                $table->dropColumn('programacion_id');
            });
        }
    }
};
