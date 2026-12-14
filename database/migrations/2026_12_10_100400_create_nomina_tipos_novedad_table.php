<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de novedad configurables.
 *
 * Los campos `afecta_salario` y `afecta_base_horas` quedan preparados para una
 * etapa posterior; en esta versión solo se usa `descuenta_auxilio`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_tipos_novedad')) {
            return;
        }

        Schema::create('nomina_tipos_novedad', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 40)->unique();
            $table->string('nombre');
            $table->boolean('descuenta_auxilio')->default(true);
            $table->boolean('afecta_salario')->default(false);
            $table->boolean('afecta_base_horas')->default(false);
            $table->boolean('activo')->default(true);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_tipos_novedad');
    }
};
