<?php

namespace App\Services\Calidad;

use Illuminate\Support\Facades\DB;

/**
 * Secuencia monotónica del consecutivo FO-GI-22.
 *
 * Vive en `servicio_cliente_consecutivos` (una sola fila, id = 1) y no en
 * `max(consecutivo)`: así borrar el último caso no recicla el folio, y dos
 * altas simultáneas se serializan con `lockForUpdate` en vez de chocar contra
 * el índice único.
 */
final class ServicioClienteConsecutivoService
{
    private const ROW_ID = 1;

    /**
     * Entrega el siguiente consecutivo y deja la secuencia avanzada.
     *
     * Debe llamarse dentro de una transacción: el bloqueo se libera al hacer
     * commit. Si la tabla trae casos con números mayores que la secuencia
     * (carga histórica), la secuencia se pone al día antes de avanzar.
     */
    public function next(): int
    {
        $ultimo = $this->lockedUltimo();
        $actual = max($ultimo, $this->maxConsecutivoEnCasos()) + 1;

        $this->persist($actual);

        return $actual;
    }

    /**
     * Registra un consecutivo puntual (carga masiva con la columna del Excel).
     *
     * Avanza la secuencia si el número entrante es mayor, para que las altas
     * posteriores sigan por encima y no repitan folios.
     */
    public function reserve(int $consecutivo): void
    {
        $ultimo = $this->lockedUltimo();

        if ($consecutivo > $ultimo) {
            $this->persist($consecutivo);
        }
    }

    private function lockedUltimo(): int
    {
        $row = DB::table('servicio_cliente_consecutivos')
            ->where('id', self::ROW_ID)
            ->lockForUpdate()
            ->first();

        if ($row === null) {
            // Fila ausente: se siembra con el piso configurado para no arrancar en 1.
            DB::table('servicio_cliente_consecutivos')->insert([
                'id' => self::ROW_ID,
                'ultimo' => max(0, (int) config('servicio_cliente.consecutivo.inicial', 1) - 1),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $row = DB::table('servicio_cliente_consecutivos')
                ->where('id', self::ROW_ID)
                ->lockForUpdate()
                ->first();
        }

        return (int) ($row->ultimo ?? 0);
    }

    private function persist(int $ultimo): void
    {
        DB::table('servicio_cliente_consecutivos')
            ->where('id', self::ROW_ID)
            ->update(['ultimo' => $ultimo, 'updated_at' => now()]);
    }

    private function maxConsecutivoEnCasos(): int
    {
        return (int) DB::table('servicio_cliente_casos')->max('consecutivo');
    }
}
