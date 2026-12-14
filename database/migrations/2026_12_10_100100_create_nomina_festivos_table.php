<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Festivos de Colombia editables por año.
 *
 * Los domingos no se guardan: el motor los considera festivos siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_festivos')) {
            return;
        }

        Schema::create('nomina_festivos', function (Blueprint $table): void {
            $table->id();
            $table->date('fecha')->unique();
            $table->unsignedSmallInteger('anio');
            $table->string('nombre');
            $table->boolean('es_generado')->default(false);
            $table->timestamps();

            $table->index('anio');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_festivos');
    }
};
