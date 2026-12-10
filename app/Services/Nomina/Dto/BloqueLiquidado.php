<?php

namespace App\Services\Nomina\Dto;

use App\Enums\Nomina\CategoriaHora;
use App\Enums\Nomina\ModoCalculo;
use App\Support\Nomina\Horas;

/**
 * Subtotal de un bloque (semana A/B/C/D o día suelto 15/30/31).
 */
final class BloqueLiquidado
{
    /** @var array<string, int> */
    public array $unidadesCategoria = [];

    /**
     * @param  list<string>  $dias
     */
    public function __construct(
        public readonly string $codigo,
        public readonly string $etiqueta,
        public readonly array $dias,
        public readonly int $objetivoUnidades,
        public readonly bool $esSemana,
        public int $unidadesBasicas = 0,
    ) {
        foreach (CategoriaHora::valorables() as $categoria) {
            $this->unidadesCategoria[$categoria->value] = 0;
        }
    }

    public function sumarCategoria(CategoriaHora $categoria, int $unidades): void
    {
        $this->unidadesCategoria[$categoria->value] =
            ($this->unidadesCategoria[$categoria->value] ?? 0) + $unidades;
    }

    public function categoria(CategoriaHora $categoria): int
    {
        return $this->unidadesCategoria[$categoria->value] ?? 0;
    }

    public function totalExtras(): int
    {
        $total = 0;

        foreach ([CategoriaHora::Hed, CategoriaHora::Hen, CategoriaHora::Hefd, CategoriaHora::Hefn] as $categoria) {
            $total += $this->categoria($categoria);
        }

        return $total;
    }

    public function totalTrabajado(): int
    {
        return $this->unidadesBasicas + $this->totalExtras();
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(ModoCalculo $modo): array
    {
        $categorias = [];

        foreach (CategoriaHora::valorables() as $categoria) {
            $categorias[$categoria->value] = Horas::formatear($this->categoria($categoria), $modo);
        }

        return [
            'codigo' => $this->codigo,
            'etiqueta' => $this->etiqueta,
            'dias' => $this->dias,
            'es_semana' => $this->esSemana,
            'objetivo_horas' => Horas::formatear($this->objetivoUnidades, $modo),
            'horas_total' => Horas::formatear($this->totalTrabajado(), $modo),
            'horas_basicas' => Horas::formatear($this->unidadesBasicas, $modo),
            'categorias' => $categorias,
        ];
    }
}
