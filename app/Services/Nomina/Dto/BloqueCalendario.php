<?php

namespace App\Services\Nomina\Dto;

/**
 * Bloque del calendario de la quincena.
 */
final class BloqueCalendario
{
    /**
     * @param  list<string>  $dias
     */
    public function __construct(
        public readonly string $codigo,
        public readonly string $etiqueta,
        public readonly array $dias,
        public readonly bool $esSemana,
        public readonly ?int $numeroSemana = null,
    ) {}

    public function primerDia(): string
    {
        return $this->dias[0];
    }

    public function ultimoDia(): string
    {
        return $this->dias[count($this->dias) - 1];
    }

    public function contiene(string $fecha): bool
    {
        return in_array($fecha, $this->dias, true);
    }
}
