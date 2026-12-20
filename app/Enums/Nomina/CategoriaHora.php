<?php

namespace App\Enums\Nomina;

enum CategoriaHora: string
{
    case Basica = 'basica';
    case Rn = 'rn';
    case Rfd = 'rfd';
    case Rfn = 'rfn';
    case Hed = 'hed';
    case Hen = 'hen';
    case Hefd = 'hefd';
    case Hefn = 'hefn';

    public function label(): string
    {
        return match ($this) {
            self::Basica => 'Básica',
            self::Rn => 'RN',
            self::Rfd => 'RFD',
            self::Rfn => 'RFN',
            self::Hed => 'HED',
            self::Hen => 'HEN',
            self::Hefd => 'HEFD',
            self::Hefn => 'HEFN',
        };
    }

    public function esRecargo(): bool
    {
        return in_array($this, [self::Rn, self::Rfd, self::Rfn], true);
    }

    public function esExtra(): bool
    {
        return in_array($this, [self::Hed, self::Hen, self::Hefd, self::Hefn], true);
    }

    /**
     * Categorías que se valoran en pesos.
     *
     * @return list<self>
     */
    public static function valorables(): array
    {
        return [self::Rn, self::Rfd, self::Rfn, self::Hed, self::Hen, self::Hefd, self::Hefn];
    }
}
