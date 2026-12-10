<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Empleados del módulo transversal de nómina.
 *
 * La cédula y el nombre son propios del módulo para permitir casos de prueba y
 * empleados que aún no están en la ficha. El vínculo con ficha es opcional.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_empleados')) {
            return;
        }

        Schema::create('nomina_empleados', function (Blueprint $table): void {
            $table->id();
            $table->string('cedula', 30)->unique();
            $table->string('nombre');
            $table->boolean('activo')->default(true);
            $table->foreignId('employee_ficha_profile_id')
                ->nullable()
                ->constrained('employee_ficha_profiles')
                ->nullOnDelete();
            $table->text('notas')->nullable();
            $table->timestamps();

            $table->index('activo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_empleados');
    }
};
