<?php

namespace App\Enums\Nomina;

enum Quincena: int
{
    case Primera = 1;
    case Segunda = 2;

    public function label(): string
    {
        return match ($this) {
            self::Primera => 'Quincena 1',
            self::Segunda => 'Quincena 2',
        };
    }

    /**
     * Primera fecha del mes que pertenece a la quincena.
     */
    public function diaInicio(): int
    {
        return $this === self::Primera ? 1 : 16;
    }

    /**
     * Último día nominal de la quincena. El calendario recorta al último día
     * real del mes.
     */
    public function diaFin(): int
    {
        return $this === self::Primera ? 15 : 31;
    }

    /**
     * Indica si un día del mes pertenece a esta quincena.
     */
    public function contieneDia(int $dia): bool
    {
        return $dia >= $this->diaInicio() && $dia <= $this->diaFin();
    }

    /**
     * @return array<int, string>
     */
    public static function options(): array
    {
        return [
            self::Primera->value => self::Primera->label(),
            self::Segunda->value => self::Segunda->label(),
        ];
    }
}
