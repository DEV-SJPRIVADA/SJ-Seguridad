<?php

namespace App\Services\Nomina\Dto;

/**
 * Datos del empleado que necesita el cálculo puro.
 */
final class EmpleadoNomina
{
    public function __construct(
        public readonly int $id,
        public readonly string $cedula,
        public readonly string $nombre,
        public readonly int $salario,
        public readonly int $deduccionesFijasQuincena = 0,
    ) {}
}
