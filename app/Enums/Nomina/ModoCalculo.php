<?php

namespace App\Enums\Nomina;

enum ModoCalculo: string
{
    case Exacto = 'exacto';
    case CompatibleExcel = 'compatible_excel';

    public function label(): string
    {
        return match ($this) {
            self::Exacto => 'Exacto',
            self::CompatibleExcel => 'Compatible Excel (solo comparación)',
        };
    }

    public function esCompatible(): bool
    {
        return $this === self::CompatibleExcel;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Exacto->value => self::Exacto->label(),
            self::CompatibleExcel->value => self::CompatibleExcel->label(),
        ];
    }
}
