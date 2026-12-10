<?php

namespace App\Exceptions\Nomina;

use RuntimeException;

/**
 * Turno inválido: hora mal formada, duración no permitida o solape.
 */
class TurnoInvalidoException extends RuntimeException
{
    /**
     * @param  list<string>  $errores
     */
    public function __construct(public readonly array $errores)
    {
        parent::__construct(implode(' ', $errores));
    }
}
