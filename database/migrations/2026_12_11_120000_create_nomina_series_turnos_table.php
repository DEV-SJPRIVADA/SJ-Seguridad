<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Series reutilizables de turnos.
 *
 * Una serie es un ciclo con nombre que se aplica desde un día concreto y se
 * repite hasta el final del mes o del año. Los días del ciclo viven en
 * `nomina_series_turnos_dias`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_series_turnos')) {
            return;
        }

        Schema::create('nomina_series_turnos', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre', 80)->unique();
            $table->string('descripcion', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_series_turnos');
    }
};
