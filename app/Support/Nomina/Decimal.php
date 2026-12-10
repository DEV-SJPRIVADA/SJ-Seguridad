<?php

namespace App\Support\Nomina;

/**
 * Aritmética decimal exacta para dinero y porcentajes.
 *
 * Todo el cálculo usa bcmath con escala alta. El redondeo a pesos se hace solo
 * al final, con reglas implementadas sobre cadenas (sin float).
 */
final class Decimal
{
    public const SCALE = 12;

    public static function of(int|string $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        $value = trim($value);

        if ($value === '' || ! is_numeric($value)) {
            return '0';
        }

        return $value;
    }

    public static function add(int|string $a, int|string $b): string
    {
        return bcadd(self::of($a), self::of($b), self::SCALE);
    }

    public static function sub(int|string $a, int|string $b): string
    {
        return bcsub(self::of($a), self::of($b), self::SCALE);
    }

    public static function mul(int|string $a, int|string $b): string
    {
        return bcmul(self::of($a), self::of($b), self::SCALE);
    }

    public static function div(int|string $a, int|string $b): string
    {
        $divisor = self::of($b);

        if (self::compare($divisor, '0') === 0) {
            return '0';
        }

        return bcdiv(self::of($a), $divisor, self::SCALE);
    }

    public static function compare(int|string $a, int|string $b): int
    {
        return bccomp(self::of($a), self::of($b), self::SCALE);
    }

    public static function max(int|string $a, int|string $b): string
    {
        return self::compare($a, $b) >= 0 ? self::of($a) : self::of($b);
    }

    public static function min(int|string $a, int|string $b): string
    {
        return self::compare($a, $b) <= 0 ? self::of($a) : self::of($b);
    }

    public static function neg(int|string $value): string
    {
        return self::mul($value, '-1');
    }

    public static function abs(int|string $value): string
    {
        return self::compare($value, '0') < 0 ? self::neg($value) : self::of($value);
    }

    public static function isZero(int|string $value): bool
    {
        return self::compare($value, '0') === 0;
    }

    public static function isNegative(int|string $value): bool
    {
        return self::compare($value, '0') < 0;
    }

    /**
     * Porcentaje sobre un monto: `amount * pct / 100`.
     */
    public static function percent(int|string $amount, int|string $pct): string
    {
        return self::div(self::mul($amount, $pct), '100');
    }

    /**
     * Redondeo al entero más cercano, mitad hacia arriba (2.5 -> 3; -2.5 -> -3).
     */
    public static function toIntHalfUp(int|string $value): int
    {
        return self::roundToInt(self::of($value), false);
    }

    /**
     * Redondeo al entero más cercano con mitad al par (2.5 -> 2; 3.5 -> 4).
     */
    public static function toIntHalfEven(int|string $value): int
    {
        return self::roundToInt(self::of($value), true);
    }

    /**
     * Redondea a N decimales con mitad al par y devuelve cadena.
     */
    public static function roundHalfEven(int|string $value, int $decimals): string
    {
        $factor = bcpow('10', (string) max(0, $decimals), 0);
        $shifted = bcmul(self::of($value), $factor, 0);
        $rounded = self::toIntHalfEven($shifted);

        return bcdiv((string) $rounded, $factor, $decimals);
    }

    /**
     * Redondea a N decimales con mitad hacia arriba y devuelve cadena.
     */
    public static function roundHalfUp(int|string $value, int $decimals): string
    {
        $factor = bcpow('10', (string) max(0, $decimals), 0);
        $shifted = bcmul(self::of($value), $factor, 0);
        $rounded = self::toIntHalfUp($shifted);

        return bcdiv((string) $rounded, $factor, $decimals);
    }

    private static function roundToInt(string $value, bool $halfEven): int
    {
        $negative = str_starts_with($value, '-');
        $absolute = $negative ? substr($value, 1) : $value;
        [$integer, $fraction] = array_pad(explode('.', $absolute, 2), 2, '');

        $integer = $integer === '' ? '0' : $integer;
        $first = (int) ($fraction[0] ?? '0');
        $rest = substr($fraction, 1);
        $hasRest = $rest !== '' && trim($rest, '0') !== '';

        $roundUp = false;

        if ($first > 5) {
            $roundUp = true;
        } elseif ($first === 5) {
            if ($hasRest) {
                $roundUp = true;
            } elseif ($halfEven) {
                $roundUp = ((int) substr($integer, -1)) % 2 !== 0;
            } else {
                $roundUp = true;
            }
        }

        if ($roundUp) {
            $integer = bcadd($integer, '1', 0);
        }

        $result = (int) $integer;

        return $negative ? -$result : $result;
    }
}
