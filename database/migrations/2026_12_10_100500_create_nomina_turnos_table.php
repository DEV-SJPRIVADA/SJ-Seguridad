<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Turnos reales por empleado y fecha.
 *
 * Un día puede tener n turnos (la UI muestra 2). `orden` conserva el orden de
 * digitación; la validación de solapes se hace en servicio/FormRequest.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_turnos')) {
            return;
        }

        Schema::create('nomina_turnos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empleado_id')->constrained('nomina_empleados')->cascadeOnDelete();
            $table->date('fecha');
            $table->unsignedSmallInteger('orden')->default(1);
            $table->time('entrada');
            $table->time('salida');
            $table->string('notas')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['empleado_id', 'fecha', 'orden']);
            $table->index(['empleado_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_turnos');
    }
};
