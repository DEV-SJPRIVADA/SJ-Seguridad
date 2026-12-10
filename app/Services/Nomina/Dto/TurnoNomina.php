<?php

namespace App\Services\Nomina\Dto;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Turno real digitado por el usuario.
 *
 * Si la salida es menor o igual a la entrada, termina al día siguiente. La
 * validación de entrada = salida (24 h) se hace antes de llegar al motor.
 */
final class TurnoNomina
{
    public function __construct(
        public readonly string $fecha,
        public readonly string $entrada,
        public readonly string $salida,
        public readonly int $orden = 1,
    ) {}

    public function inicio(): DateTimeImmutable
    {
        return $this->fechaHora($this->fecha, $this->entrada);
    }

    public function fin(): DateTimeImmutable
    {
        $inicio = $this->inicio();
        $fin = $this->fechaHora($this->fecha, $this->salida);

        if ($this->salida <= $this->entrada) {
            $fin = $fin->modify('+1 day');
        }

        return $fin;
    }

    public function duracionMinutos(): int
    {
        return intdiv($this->fin()->getTimestamp() - $this->inicio()->getTimestamp(), 60);
    }

    public function cruzaMedianoche(): bool
    {
        return $this->salida <= $this->entrada;
    }

    private function fechaHora(string $fecha, string $hora): DateTimeImmutable
    {
        $normalizada = substr($hora, 0, 5);
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $fecha.' '.$normalizada,
            new DateTimeZone('America/Bogota'),
        );

        if (! $date instanceof DateTimeImmutable) {
            throw new \InvalidArgumentException("Hora inválida: {$hora}.");
        }

        return $date;
    }
}
