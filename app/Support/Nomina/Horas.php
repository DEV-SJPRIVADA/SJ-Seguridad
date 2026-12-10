<?php

namespace App\Support\Nomina;

use App\Enums\Nomina\ModoCalculo;

/**
 * Conversión entre minutos, décimas de hora y texto.
 *
 * En modo exacto la unidad interna es el minuto. En modo compatible Excel la
 * unidad es la décima de hora, redondeada con mitad al par por día/categoría.
 */
final class Horas
{
    public const MINUTOS_POR_HORA = 60;

    public const DECIMAS_POR_HORA = 10;

    /**
     * Minutos a décimas de hora con redondeo mitad al par (Round de VBA).
     */
    public static function minutosADecimasHalfEven(int $minutos): int
    {
        $cociente = intdiv($minutos, 6);
        $resto = $minutos % 6;

        if ($resto > 3) {
            $cociente++;
        } elseif ($resto === 3 && $cociente % 2 !== 0) {
            $cociente++;
        }

        return $cociente;
    }

    /**
     * Convierte una unidad interna (minuto o décima) a horas decimales exactas.
     */
    public static function aHoras(int|string $unidades, ModoCalculo $modo): string
    {
        return $modo->esCompatible()
            ? Decimal::div($unidades, (string) self::DECIMAS_POR_HORA)
            : Decimal::div($unidades, (string) self::MINUTOS_POR_HORA);
    }

    /**
     * Horas para mostrar con un decimal (redondeo mitad hacia arriba).
     */
    public static function formatear(int|string $unidades, ModoCalculo $modo): string
    {
        return Decimal::roundHalfUp(self::aHoras($unidades, $modo), 1);
    }

    /**
     * Minutos a texto HH:MM (para segmentos de explicabilidad).
     */
    public static function minutosAHhMm(int $minutos): string
    {
        $signo = $minutos < 0 ? '-' : '';
        $minutos = abs($minutos);
        $horas = intdiv($minutos, 60);
        $resto = $minutos % 60;

        return sprintf('%s%d:%02d', $signo, $horas, $resto);
    }

    /**
     * Convierte minutos exactos a la unidad interna del modo.
     */
    public static function unidadesDesdeMinutos(int $minutos, ModoCalculo $modo): int
    {
        return $modo->esCompatible()
            ? self::minutosADecimasHalfEven($minutos)
            : $minutos;
    }
}
