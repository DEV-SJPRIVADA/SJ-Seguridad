<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Turno de valor fijo (TVF) por empleado, año, mes y quincena.
 *
 * Vacío equivale a cero y nunca se replica entre quincenas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_tvf_quincena')) {
            return;
        }

        Schema::create('nomina_tvf_quincena', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empleado_id')->constrained('nomina_empleados')->cascadeOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('mes');
            $table->unsignedTinyInteger('quincena');
            $table->unsignedInteger('valor')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['empleado_id', 'anio', 'mes', 'quincena']);
            $table->index(['anio', 'mes', 'quincena']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_tvf_quincena');
    }
};
