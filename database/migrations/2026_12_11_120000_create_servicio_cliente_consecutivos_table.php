<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Secuencia del consecutivo FO-GI-22.
 *
 * Antes el consecutivo salía de `max(consecutivo) + 1`, así que al borrar el
 * último caso el número se reciclaba. Con esta tabla el folio es monotónico:
 * nunca se repite y las altas simultáneas se serializan con `lockForUpdate`.
 *
 * Arranque acordado: el siguiente caso es 856 (el histórico anterior no existe
 * en la base), por eso la fila semilla queda en 855.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('servicio_cliente_consecutivos', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedInteger('ultimo')->default(0);
            $table->timestamps();
        });

        $now = now();

        // Piso acordado: el próximo folio es 856 (no existe histórico previo).
        $inicial = max(1, (int) config('servicio_cliente.consecutivo.inicial', 856));

        DB::table('servicio_cliente_consecutivos')->updateOrInsert(
            ['id' => 1],
            ['ultimo' => $inicial - 1, 'created_at' => $now, 'updated_at' => $now],
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('servicio_cliente_consecutivos');
    }
};
