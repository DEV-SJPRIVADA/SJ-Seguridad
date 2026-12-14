<?php

namespace App\Services\Nomina\Dto;

use App\Enums\Nomina\CategoriaHora;
use App\Enums\Nomina\ModoCalculo;
use App\Support\Nomina\Horas;

/**
 * Sumatoria de horas por categoría en la unidad interna del modo.
 */
final class ResumenCategorias
{
    /** @var array<string, int> */
    public array $unidadesCategoria = [];

    public function __construct(
        public readonly ModoCalculo $modo,
        public int $unidadesBasicas = 0,
        public int $unidadesTotal = 0,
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

    public function totalRecargos(): int
    {
        return $this->categoria(CategoriaHora::Rn)
            + $this->categoria(CategoriaHora::Rfd)
            + $this->categoria(CategoriaHora::Rfn);
    }

    public function totalExtras(): int
    {
        return $this->categoria(CategoriaHora::Hed)
            + $this->categoria(CategoriaHora::Hen)
            + $this->categoria(CategoriaHora::Hefd)
            + $this->categoria(CategoriaHora::Hefn);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $categorias = [];

        foreach (CategoriaHora::valorables() as $categoria) {
            $categorias[$categoria->value] = [
                'unidades' => $this->categoria($categoria),
                'horas' => Horas::formatear($this->categoria($categoria), $this->modo),
            ];
        }

        return [
            'horas_total' => Horas::formatear($this->unidadesTotal, $this->modo),
            'horas_basicas' => Horas::formatear($this->unidadesBasicas, $this->modo),
            'horas_recargos' => Horas::formatear($this->totalRecargos(), $this->modo),
            'horas_extras' => Horas::formatear($this->totalExtras(), $this->modo),
            'categorias' => $categorias,
        ];
    }
}
