<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aislamiento por área del simulador de nómina.
 *
 * El área se toma del usuario que registra el dato (`users.area_key`). Se
 * guarda una copia en el empleado (origen del alcance) y en la programación
 * del mes para poder filtrar la grilla de turnos sin recorrer empleados.
 *
 * Turnos, novedades, programados y liquidaciones se filtran de forma
 * transitiva por `empleado_id` o por su propia columna `area_key`.
 *
 * La migración es aditiva y tolera ambos motores (MySQL y SQLite de pruebas).
 * Las filas existentes quedan con `area_key` nulo: son registros de prueba y
 * solo los ve un administrador hasta que se les asigne área.
 */
return new class extends Migration
{
    /**
     * Tablas que reciben la columna de área.
     *
     * @var list<string>
     */
    private const TABLAS = ['nomina_empleados', 'nomina_programaciones'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            if (! Schema::hasTable($tabla) || Schema::hasColumn($tabla, 'area_key')) {
                continue;
            }

            Schema::table($tabla, function (Blueprint $table): void {
                $table->string('area_key', 60)->nullable()->after('id');
                $table->index('area_key');
            });
        }

        $this->recrearUnicidadProgramaciones();
    }

    /**
     * El nombre de una programación solo es único dentro de su área: cada área
     * necesita poder tener su propia «GENERAL» del mismo mes.
     */
    private function recrearUnicidadProgramaciones(): void
    {
        if (! Schema::hasTable('nomina_programaciones')
            || ! Schema::hasColumn('nomina_programaciones', 'area_key')) {
            return;
        }

        Schema::table('nomina_programaciones', function (Blueprint $table): void {
            $table->dropUnique('nomina_programaciones_periodo_nombre_unique');
        });

        Schema::table('nomina_programaciones', function (Blueprint $table): void {
            $table->unique(
                ['area_key', 'anio', 'mes', 'nombre'],
                'nomina_programaciones_area_periodo_nombre_unique',
            );
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('nomina_programaciones')
            && Schema::hasColumn('nomina_programaciones', 'area_key')) {
            Schema::table('nomina_programaciones', function (Blueprint $table): void {
                $table->dropUnique('nomina_programaciones_area_periodo_nombre_unique');
            });

            Schema::table('nomina_programaciones', function (Blueprint $table): void {
                $table->unique(['anio', 'mes', 'nombre'], 'nomina_programaciones_periodo_nombre_unique');
            });
        }

        foreach (self::TABLAS as $tabla) {
            if (! Schema::hasTable($tabla) || ! Schema::hasColumn($tabla, 'area_key')) {
                continue;
            }

            Schema::table($tabla, function (Blueprint $table): void {
                $table->dropIndex(['area_key']);
                $table->dropColumn('area_key');
            });
        }
    }
};
