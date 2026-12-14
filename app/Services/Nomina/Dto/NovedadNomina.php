<?php

namespace App\Services\Nomina\Dto;

/**
 * Novedad de una fecha concreta.
 */
final class NovedadNomina
{
    public function __construct(
        public readonly string $fecha,
        public readonly string $tipoCodigo,
        public readonly bool $descuentaAuxilio,
        public readonly bool $afectaSalario = false,
        public readonly bool $afectaBaseHoras = false,
    ) {}
}
