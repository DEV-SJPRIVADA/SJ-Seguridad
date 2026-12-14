<?php

namespace App\Enums\Nomina;

enum TipoUso: string
{
    case Validacion = 'validacion';
    case Oficial = 'oficial';

    public function label(): string
    {
        return match ($this) {
            self::Validacion => 'Validación de costos',
            self::Oficial => 'Liquidación oficial',
        };
    }
}
