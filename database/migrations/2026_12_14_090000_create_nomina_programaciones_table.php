<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Programaciones con nombre de turnos por mes.
 *
 * Cada programación agrupa empleados de un periodo (año + mes) y los empleados
 * siguen viviendo en `nomina_turnos_programacion` con la referencia
 * `programacion_id`. La migración es aditiva y crea una programación GENERAL
 * por cada periodo que ya tuviera empleados programados.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nomina_programaciones')) {
            Schema::create('nomina_programaciones', function (Blueprint $table): void {
                $table->id();
                $table->string('nombre', 80);
                $table->unsignedSmallInteger('anio');
                $table->unsignedTinyInteger('mes');
                $table->string('notas', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['anio', 'mes', 'nombre'], 'nomina_programaciones_periodo_nombre_unique');
                $table->index(['anio', 'mes']);
            });
        }

        if (Schema::hasTable('nomina_turnos_programacion')) {
            if (! Schema::hasColumn('nomina_turnos_programacion', 'programacion_id')) {
                Schema::table('nomina_turnos_programacion', function (Blueprint $table): void {
                    $table->unsignedBigInteger('programacion_id')->nullable()->after('empleado_id');
                    $table->index(['programacion_id', 'anio', 'mes'], 'nomina_turnos_prog_programacion_idx');
                });
            }

            $this->backfillGeneral();
        }
    }

    /**
     * Migra lo ya programado a una programación GENERAL por periodo.
     */
    private function backfillGeneral(): void
    {
        $periodos = DB::table('nomina_turnos_programacion')
            ->select('anio', 'mes')
            ->distinct()
            ->orderBy('anio')
            ->orderBy('mes')
            ->get();

        foreach ($periodos as $periodo) {
            $anio = (int) $periodo->anio;
            $mes = (int) $periodo->mes;

            $programacionId = DB::table('nomina_programaciones')
                ->where('anio', $anio)
                ->where('mes', $mes)
                ->where('nombre', 'GENERAL')
                ->value('id');

            if ($programacionId === null) {
                $ahora = now();

                $programacionId = DB::table('nomina_programaciones')->insertGetId([
                    'nombre' => 'GENERAL',
                    'anio' => $anio,
                    'mes' => $mes,
                    'notas' => null,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }

            DB::table('nomina_turnos_programacion')
                ->where('anio', $anio)
                ->where('mes', $mes)
                ->whereNull('programacion_id')
                ->update(['programacion_id' => $programacionId]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('nomina_turnos_programacion') && Schema::hasColumn('nomina_turnos_programacion', 'programacion_id')) {
            Schema::table('nomina_turnos_programacion', function (Blueprint $table): void {
                $table->dropIndex('nomina_turnos_prog_programacion_idx');
                $table->dropColumn('programacion_id');
            });
        }

        Schema::dropIfExists('nomina_programaciones');
    }
};
