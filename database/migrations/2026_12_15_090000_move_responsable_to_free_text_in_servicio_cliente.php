<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FO-GI-22: «Responsable» deja de ser catálogo y pasa a texto libre.
 *
 * - Agrega `servicio_cliente_casos.responsable` (texto).
 * - Copia el nombre del catálogo a los casos existentes.
 * - Elimina la FK `responsable_id` y la tabla `servicio_cliente_responsables`.
 *
 * Compatible MySQL 8 y sqlite (:memory: en tests).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('servicio_cliente_casos', 'responsable')) {
            Schema::table('servicio_cliente_casos', function (Blueprint $table): void {
                $table->string('responsable', 150)->nullable()->after('accion_realizar');
            });
        }

        $this->copyCatalogNamesToText();

        if (Schema::hasColumn('servicio_cliente_casos', 'responsable_id')) {
            // Se suelta la FK y la columna en el mismo blueprint: en sqlite el
            // alter reconstruye la tabla y así no queda la FK huérfana.
            Schema::table('servicio_cliente_casos', function (Blueprint $table): void {
                $table->dropForeign(['responsable_id']);
                $table->dropColumn('responsable_id');
            });
        }

        Schema::dropIfExists('servicio_cliente_responsables');
    }

    public function down(): void
    {
        if (! Schema::hasTable('servicio_cliente_responsables')) {
            Schema::create('servicio_cliente_responsables', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name', 150);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('servicio_cliente_casos', 'responsable_id')) {
            $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';

            Schema::table('servicio_cliente_casos', function (Blueprint $table) use ($isSqlite): void {
                if ($isSqlite) {
                    $table->unsignedBigInteger('responsable_id')->nullable();

                    return;
                }

                $table->foreignId('responsable_id')
                    ->nullable()
                    ->after('accion_realizar')
                    ->constrained('servicio_cliente_responsables')
                    ->restrictOnDelete();
            });
        }

        if (Schema::hasColumn('servicio_cliente_casos', 'responsable')) {
            Schema::table('servicio_cliente_casos', function (Blueprint $table): void {
                $table->dropColumn('responsable');
            });
        }
    }

    /**
     * Copia el nombre del catálogo al nuevo campo de texto antes de borrar la FK.
     * El respaldo queda en MAYÚSCULAS para mantener la convención del módulo.
     */
    private function copyCatalogNamesToText(): void
    {
        if (! Schema::hasTable('servicio_cliente_responsables')
            || ! Schema::hasColumn('servicio_cliente_casos', 'responsable_id')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            DB::statement('
                UPDATE servicio_cliente_casos
                SET responsable = upper((
                    SELECT name
                    FROM servicio_cliente_responsables
                    WHERE servicio_cliente_responsables.id = servicio_cliente_casos.responsable_id
                ))
                WHERE responsable IS NULL AND responsable_id IS NOT NULL
            ');

            return;
        }

        DB::table('servicio_cliente_casos')
            ->whereNull('servicio_cliente_casos.responsable')
            ->whereNotNull('servicio_cliente_casos.responsable_id')
            ->join('servicio_cliente_responsables', 'servicio_cliente_responsables.id', '=', 'servicio_cliente_casos.responsable_id')
            ->update(['servicio_cliente_casos.responsable' => DB::raw('upper(servicio_cliente_responsables.name)')]);
    }
};
