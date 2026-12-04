<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grupo del centro de trabajo.
 *
 * `payroll_catalog_items` es un catálogo compartido por ~24 tipos
 * (EPS, AFP, cargos, ciudades…). Solo el tipo `work_center` usa esta columna,
 * por eso es nullable: los demás tipos la dejan vacía.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('payroll_catalog_items', 'commercial_client_group_id')) {
            return;
        }

        $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        Schema::table('payroll_catalog_items', function (Blueprint $table) use ($isSqlite): void {
            if ($isSqlite) {
                // SQLite no permite agregar claves foráneas a una tabla existente.
                $table->unsignedBigInteger('commercial_client_group_id')->nullable();
            } else {
                $table->foreignId('commercial_client_group_id')
                    ->nullable()
                    ->after('name')
                    ->constrained('commercial_client_groups')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('payroll_catalog_items', 'commercial_client_group_id')) {
            return;
        }

        $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';

        Schema::table('payroll_catalog_items', function (Blueprint $table) use ($isSqlite): void {
            if (! $isSqlite) {
                $table->dropForeign(['commercial_client_group_id']);
            }

            $table->dropColumn('commercial_client_group_id');
        });
    }
};
