<?php

namespace App\Services\Nomina\Dto;

use App\Enums\Nomina\CategoriaHora;

final class SegmentoDia
{
    public function __construct(
        public readonly string $inicio,
        public readonly string $fin,
        public readonly int $minutos,
        public readonly ?CategoriaHora $categoria,
        public readonly bool $esBase,
        public readonly bool $esExtra,
        public readonly bool $esFestivo,
        public readonly bool $esNocturno,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'inicio' => $this->inicio,
            'fin' => $this->fin,
            'minutos' => $this->minutos,
            'categoria' => $this->categoria?->value,
            'categoria_label' => $this->categoria?->label(),
            'es_base' => $this->esBase,
            'es_extra' => $this->esExtra,
            'es_festivo' => $this->esFestivo,
            'es_nocturno' => $this->esNocturno,
        ];
    }
}
