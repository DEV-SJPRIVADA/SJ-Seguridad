<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Novedades por empleado y fecha.
 *
 * Los rangos se expanden a una fila por día. `descuenta_auxilio` es un snapshot
 * del tipo al momento de registrar la novedad.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_novedades')) {
            return;
        }

        Schema::create('nomina_novedades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empleado_id')->constrained('nomina_empleados')->cascadeOnDelete();
            $table->date('fecha');
            $table->foreignId('tipo_novedad_id')->constrained('nomina_tipos_novedad')->restrictOnDelete();
            $table->boolean('descuenta_auxilio')->default(true);
            $table->string('notas')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['empleado_id', 'fecha', 'tipo_novedad_id']);
            $table->index(['empleado_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_novedades');
    }
};
