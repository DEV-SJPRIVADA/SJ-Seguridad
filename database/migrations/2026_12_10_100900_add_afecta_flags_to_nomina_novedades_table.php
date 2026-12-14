<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Snapshots de los efectos de la novedad al momento de registrarla.
 *
 * `descuenta_auxilio` ya existía; se agregan `afecta_salario` y
 * `afecta_base_horas` para que un cambio posterior en el tipo no altere
 * novedades históricas. Los valores por defecto son `false`, que es lo que
 * tenían los tipos sembrados antes de esta versión.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nomina_novedades')) {
            return;
        }

        if (! Schema::hasColumn('nomina_novedades', 'afecta_salario')) {
            Schema::table('nomina_novedades', function (Blueprint $table): void {
                $table->boolean('afecta_salario')->default(false)->after('descuenta_auxilio');
            });
        }

        if (! Schema::hasColumn('nomina_novedades', 'afecta_base_horas')) {
            Schema::table('nomina_novedades', function (Blueprint $table): void {
                $table->boolean('afecta_base_horas')->default(false)->after('afecta_salario');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('nomina_novedades')) {
            return;
        }

        if (Schema::hasColumn('nomina_novedades', 'afecta_base_horas')) {
            Schema::table('nomina_novedades', function (Blueprint $table): void {
                $table->dropColumn('afecta_base_horas');
            });
        }

        if (Schema::hasColumn('nomina_novedades', 'afecta_salario')) {
            Schema::table('nomina_novedades', function (Blueprint $table): void {
                $table->dropColumn('afecta_salario');
            });
        }
    }
};
