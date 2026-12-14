<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico salarial por empleado y vigencia.
 *
 * `deducciones_fijas_quincena` es el seguro u otra deducción que se aplica en
 * ambas quincenas en modo exacto.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_empleado_salarios')) {
            return;
        }

        Schema::create('nomina_empleado_salarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empleado_id')->constrained('nomina_empleados')->cascadeOnDelete();
            $table->unsignedInteger('salario');
            $table->unsignedInteger('deducciones_fijas_quincena')->default(0);
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['empleado_id', 'vigente_desde']);
            $table->index(['empleado_id', 'vigente_hasta']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_empleado_salarios');
    }
};
