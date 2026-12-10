<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Parámetros de nómina con vigencia por fecha.
 *
 * Cada día del periodo usa la fila vigente en su fecha. Un cambio de ley se
 * registra como una nueva fila (nueva vigencia), no editando el pasado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nomina_parametros')) {
            return;
        }

        Schema::create('nomina_parametros', function (Blueprint $table): void {
            $table->id();
            $table->date('vigente_desde');
            $table->date('vigente_hasta')->nullable();

            $table->unsignedSmallInteger('dias_base_quincena')->default(15);
            $table->unsignedSmallInteger('horas_base_semana_1')->default(44);
            $table->unsignedSmallInteger('horas_base_semana_2')->default(44);
            $table->unsignedSmallInteger('horas_base_semana_3')->default(44);
            $table->unsignedSmallInteger('horas_base_semana_4')->default(44);
            $table->unsignedSmallInteger('horas_base_dia_suelto')->default(8);
            $table->unsignedSmallInteger('divisor_horas')->default(220);
            $table->unsignedSmallInteger('divisor_dias')->default(30);

            $table->unsignedTinyInteger('nocturno_inicio')->default(19);
            $table->unsignedTinyInteger('nocturno_fin')->default(6);

            $table->unsignedInteger('smmlv')->default(0);
            $table->unsignedInteger('auxilio_transporte')->default(0);

            $table->decimal('pct_rn', 6, 2)->default(35);
            $table->decimal('pct_rfd', 6, 2)->default(80);
            $table->decimal('pct_rfn', 6, 2)->default(115);
            $table->decimal('pct_hed', 6, 2)->default(125);
            $table->decimal('pct_hen', 6, 2)->default(175);
            $table->decimal('pct_hefd', 6, 2)->default(205);
            $table->decimal('pct_hefn', 6, 2)->default(255);

            $table->decimal('pct_salud', 6, 2)->default(4);
            $table->decimal('pct_pension', 6, 2)->default(4);
            $table->decimal('ibc_piso_smmlv', 6, 2)->default(1);
            $table->decimal('ibc_tope_smmlv', 6, 2)->default(25);
            $table->boolean('tvf_constitutivo_salario')->default(true);
            $table->string('redondeo_modo', 20)->default('peso');

            $table->text('notas')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('vigente_desde');
            $table->index('vigente_hasta');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nomina_parametros');
    }
};
