<?php

namespace App\Services\Calidad;

/**
 * Error de una fila de la carga masiva FO-GI-22 con el campo que lo causó.
 *
 * Permite que el reporte de errores señale «Cliente», «Tipología», etc.
 * en lugar de etiquetar todo como Tipología.
 */
final class ServicioClienteImportRowException extends \InvalidArgumentException
{
    public function __construct(
        string $message,
        public readonly string $field = '',
        public readonly string $fieldLabel = '',
    ) {
        parent::__construct($message);
    }
}
