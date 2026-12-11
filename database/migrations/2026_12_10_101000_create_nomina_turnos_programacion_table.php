<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Empleados incluidos en la programación de turnos de un mes.
 *
 * La grilla de turnos muestra solo a quien esté aquí. Es una lista curada: el
 * empleado ya existe en el catálogo del módulo y se agrega o se quita de la
 * programación del periodo sin borrar sus turnos históricos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_turnos_programacion')) {
            return;
        }

        Schema::create('nomina_turnos_programacion', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empleado_id')->constrained('nomina_empleados')->cascadeOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('mes');
            // Orden manual dentro del mes (se agrega al final por defecto).
            $table->unsignedSmallInteger('orden')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['empleado_id', 'anio', 'mes']);
            $table->index(['anio', 'mes', 'orden']);
        });

        $this->backfillDesdeTurnos();
    }

    /**
     * Incorpora a la programación a quien ya tenía turnos cargados.
     *
     * Sin esto, los meses con turnos registrados antes de existir esta tabla
     * aparecerían vacíos en la grilla. Se resuelve en PHP para no depender de
     * funciones de fecha distintas entre MySQL y SQLite.
     */
    private function backfillDesdeTurnos(): void
    {
        if (! Schema::hasTable('nomina_turnos')) {
            return;
        }

        $filas = DB::table('nomina_turnos')
            ->select('empleado_id', 'fecha')
            ->orderBy('empleado_id')
            ->orderBy('fecha')
            ->get();

        $periodos = [];

        foreach ($filas as $fila) {
            $fecha = (string) $fila->fecha;
            $anio = (int) substr($fecha, 0, 4);
            $mes = (int) substr($fecha, 5, 2);

            if ($anio <= 0 || $mes <= 0) {
                continue;
            }

            $clave = $fila->empleado_id.'|'.$anio.'|'.$mes;

            if (isset($periodos[$clave])) {
                continue;
            }

            $periodos[$clave] = [
                'empleado_id' => (int) $fila->empleado_id,
                'anio' => $anio,
                'mes' => $mes,
                'orden' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk(array_values($periodos), 200) as $lote) {
            DB::table('nomina_turnos_programacion')->insertOrIgnore($lote);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_turnos_programacion');
    }
};
