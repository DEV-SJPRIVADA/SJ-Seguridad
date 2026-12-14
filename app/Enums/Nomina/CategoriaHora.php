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
     * Categoría de recargo a la que se convierte una hora extra al completar
     * la base semanal (ajuste de horas).
     */
    public function recargoAlConvertirBase(): ?self
    {
        return match ($this) {
            self::Hen => self::Rn,
            self::Hefd => self::Rfd,
            self::Hefn => self::Rfn,
            default => null,
        };
    }

    /**
     * Orden estricto del ajuste de base: HED, HEN, HEFD, HEFN.
     *
     * @return list<self>
     */
    public static function ordenAjusteBase(): array
    {
        return [self::Hed, self::Hen, self::Hefd, self::Hefn];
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
