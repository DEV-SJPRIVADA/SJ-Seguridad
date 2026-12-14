<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resultados guardados de nómina.
 *
 * `tipo_uso` separa las validaciones transversales (Comercial, Planeación,
 * Programación) de la liquidación oficial que se construirá después en Admin
 * y Financiero. El único incluye `tipo_uso` para que ambas puedan coexistir.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_liquidaciones')) {
            return;
        }

        Schema::create('nomina_liquidaciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empleado_id')->constrained('nomina_empleados')->restrictOnDelete();
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('mes');
            $table->unsignedTinyInteger('quincena');
            $table->string('tipo_uso', 20)->default('validacion');
            $table->string('area_key', 40)->nullable();
            $table->string('modo_calculo', 20)->default('exacto');

            $table->unsignedInteger('salario_base');
            $table->unsignedInteger('salario_quincena');
            $table->unsignedSmallInteger('dias_base');

            $table->unsignedInteger('horas_total')->default(0);
            $table->unsignedInteger('horas_basicas')->default(0);
            $table->unsignedInteger('horas_rn')->default(0);
            $table->unsignedInteger('horas_rfd')->default(0);
            $table->unsignedInteger('horas_rfn')->default(0);
            $table->unsignedInteger('horas_hed')->default(0);
            $table->unsignedInteger('horas_hen')->default(0);
            $table->unsignedInteger('horas_hefd')->default(0);
            $table->unsignedInteger('horas_hefn')->default(0);

            $table->unsignedInteger('valor_rn')->default(0);
            $table->unsignedInteger('valor_rfd')->default(0);
            $table->unsignedInteger('valor_rfn')->default(0);
            $table->unsignedInteger('valor_hed')->default(0);
            $table->unsignedInteger('valor_hen')->default(0);
            $table->unsignedInteger('valor_hefd')->default(0);
            $table->unsignedInteger('valor_hefn')->default(0);

            $table->unsignedInteger('total_recargos')->default(0);
            $table->unsignedInteger('total_extras')->default(0);
            $table->unsignedInteger('t_dev')->default(0);
            $table->unsignedInteger('auxilio')->default(0);
            $table->unsignedInteger('tvf')->default(0);
            $table->unsignedSmallInteger('dias_novedad')->default(0);
            $table->unsignedInteger('ibc')->default(0);
            $table->unsignedInteger('salud')->default(0);
            $table->unsignedInteger('pension')->default(0);
            $table->unsignedInteger('otras_deducciones')->default(0);
            $table->integer('neto')->default(0);

            $table->json('parametros_snapshot')->nullable();
            $table->json('detalle_json')->nullable();
            $table->timestamp('calculado_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['empleado_id', 'anio', 'mes', 'quincena', 'tipo_uso'], 'nomina_liq_periodo_uso_unique');
            $table->index(['anio', 'mes', 'quincena']);
            $table->index(['area_key', 'anio', 'mes']);
            $table->index('tipo_uso');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_liquidaciones');
    }
};
