<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Días que componen una serie de turnos.
 *
 * `orden` es la posición dentro del ciclo (1..N). Un día puede ser de descanso
 * o tener hasta dos turnos, con las mismas reglas de hora militar que un turno
 * real. Los tiempos se guardan nullable para representar el descanso sin
 * columnas adicionales.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_series_turnos_dias')) {
            return;
        }

        Schema::create('nomina_series_turnos_dias', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('serie_id')->constrained('nomina_series_turnos')->cascadeOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->boolean('descanso')->default(false);
            $table->time('entrada1')->nullable();
            $table->time('salida1')->nullable();
            $table->time('entrada2')->nullable();
            $table->time('salida2')->nullable();
            $table->string('notas', 255)->nullable();
            $table->timestamps();

            $table->unique(['serie_id', 'orden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_series_turnos_dias');
    }
};
