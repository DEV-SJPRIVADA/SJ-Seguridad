<?php

namespace App\Exceptions\Nomina;

use RuntimeException;

/**
 * No hay parámetros vigentes para una o más fechas del periodo.
 */
class ParametrosNoVigentesException extends RuntimeException
{
    /**
     * @param  list<string>  $fechas
     */
    public function __construct(public readonly array $fechas)
    {
        parent::__construct('Falta vigencia de parámetros de nómina para: '.implode(', ', $fechas));
    }
}
