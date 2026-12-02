<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Segundo parámetro de Ficha: la carta de Pendientes exige ficha completa
 * y solo entonces el registro pasa a En ficha. Desactivado = flujo actual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_ficha_operation_settings', function (Blueprint $table): void {
            $table->boolean('contract_requires_complete_ficha')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('employee_ficha_operation_settings', function (Blueprint $table): void {
            $table->dropColumn('contract_requires_complete_ficha');
        });
    }
};
