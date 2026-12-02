<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Parámetro único de Ficha empleados: define en qué momento se abren las colas
 * operativas (cursos, acreditaciones, psicofísicos) de una persona contratada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_ficha_operation_settings', function (Blueprint $table): void {
            $table->id();
            // true = las colas se abren al pasar a ficha (Gestionar empleado / alta manual).
            // false = las colas se abren al marcar Contratado (comportamiento previo).
            $table->boolean('queues_require_ficha')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_ficha_operation_settings');
    }
};
