<?php

namespace App\Services\Nomina;

use App\Enums\Nomina\ModoCalculo;
use App\Enums\Nomina\Quincena;
use App\Exceptions\Nomina\ParametrosNoVigentesException;
use App\Services\Nomina\Dto\BloqueCalendario;
use App\Services\Nomina\Dto\ParametrosNomina;
use App\Support\Nomina\Horas;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Calendario de la quincena y bloques de base.
 *
 * Quincena 1: A (1-7), B (8-14), día 15.
 * Quincena 2: C (16-22), D (23-29), días 30 y 31 si existen.
 */
final class CalendarioQuincena
{
    private const ZONA = 'America/Bogota';

    public function __construct(
        public readonly int $anio,
        public readonly int $mes,
        public readonly Quincena $quincena,
        private readonly array $parametrosPorFecha,
    ) {}

    public function diasEnMes(): int
    {
        return (int) $this->fecha(sprintf('%04d-%02d-01', $this->anio, $this->mes))->format('t');
    }

    /**
     * @return list<string>
     */
    public function dias(): array
    {
        $dias = [];
        $inicio = $this->quincena->diaInicio();
        $fin = min($this->quincena->diaFin(), $this->diasEnMes());

        for ($dia = $inicio; $dia <= $fin; $dia++) {
            $dias[] = $this->fechaConDia($dia);
        }

        return $dias;
    }

    /**
     * @return list<BloqueCalendario>
     */
    public function bloques(): array
    {
        $bloques = [];

        if ($this->quincena === Quincena::Primera) {
            $bloques[] = $this->bloque('A', 'Semana 1', 1, 7, true, 1);
            $bloques[] = $this->bloque('B', 'Semana 2', 8, 14, true, 2);
            $bloques[] = $this->bloque('D15', 'Día 15', 15, 15, false);
        } else {
            $bloques[] = $this->bloque('C', 'Semana 3', 16, 22, true, 3);
            $bloques[] = $this->bloque('D', 'Semana 4', 23, 29, true, 4);
            $bloques[] = $this->bloque('D30', 'Día 30', 30, 30, false);
            $bloques[] = $this->bloque('D31', 'Día 31', 31, 31, false);
        }

        return array_values(array_filter(
            $bloques,
            static fn (BloqueCalendario $bloque): bool => $bloque->dias !== [],
        ));
    }

    /**
     * @return list<BloqueCalendario>
     */
    public function bloquesSemana(): array
    {
        return array_values(array_filter(
            $this->bloques(),
            static fn (BloqueCalendario $bloque): bool => $bloque->esSemana,
        ));
    }

    public function bloqueDeFecha(string $fecha): ?BloqueCalendario
    {
        foreach ($this->bloques() as $bloque) {
            if ($bloque->contiene($fecha)) {
                return $bloque;
            }
        }

        return null;
    }

    public function parametros(string $fecha): ParametrosNomina
    {
        if (! isset($this->parametrosPorFecha[$fecha])) {
            throw new ParametrosNoVigentesException([$fecha]);
        }

        return $this->parametrosPorFecha[$fecha];
    }

    /**
     * Base del bloque en unidades internas (minutos en exacto, décimas en
     * compatible).
     */
    public function baseBloqueUnidades(BloqueCalendario $bloque, ModoCalculo $modo): int
    {
        $parametros = $this->parametros($bloque->primerDia());
        $minutos = $bloque->esSemana
            ? $parametros->horasBaseSemana((int) $bloque->numeroSemana) * 60
            : $parametros->horasBaseDiaSuelto * 60;

        return Horas::unidadesDesdeMinutos($minutos, $modo);
    }

    /**
     * Objetivo del ajuste de base: A+B o C+D. En modo compatible es fijo 88 h.
     */
    public function objetivoAjusteUnidades(ModoCalculo $modo): int
    {
        if ($modo->esCompatible()) {
            return 88 * Horas::DECIMAS_POR_HORA;
        }

        $minutos = 0;

        foreach ($this->bloquesSemana() as $bloque) {
            $parametros = $this->parametros($bloque->primerDia());
            $minutos += $parametros->horasBaseSemana((int) $bloque->numeroSemana) * 60;
        }

        return Horas::unidadesDesdeMinutos($minutos, $modo);
    }

    public function esDomingo(string $fecha): bool
    {
        return (int) $this->fecha($fecha)->format('N') === 7;
    }

    public function esFestivo(string $fecha, array $festivos): bool
    {
        return $this->esDomingo($fecha) || isset($festivos[$fecha]);
    }

    public function fechaConDia(int $dia): string
    {
        return sprintf('%04d-%02d-%02d', $this->anio, $this->mes, $dia);
    }

    public function sumarDia(string $fecha, int $dias): string
    {
        return $this->fecha($fecha)->modify(($dias >= 0 ? '+' : '').$dias.' day')->format('Y-m-d');
    }

    private function bloque(
        string $codigo,
        string $etiqueta,
        int $desde,
        int $hasta,
        bool $esSemana,
        ?int $numeroSemana = null,
    ): BloqueCalendario {
        $dias = [];
        $ultimo = min($hasta, $this->diasEnMes());

        for ($dia = $desde; $dia <= $ultimo; $dia++) {
            if ($dia >= 1) {
                $dias[] = $this->fechaConDia($dia);
            }
        }

        return new BloqueCalendario($codigo, $etiqueta, $dias, $esSemana, $numeroSemana);
    }

    private function fecha(string $fecha): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha, new DateTimeZone(self::ZONA));

        if (! $date instanceof DateTimeImmutable) {
            throw new \InvalidArgumentException("Fecha inválida: {$fecha}.");
        }

        return $date;
    }
}
