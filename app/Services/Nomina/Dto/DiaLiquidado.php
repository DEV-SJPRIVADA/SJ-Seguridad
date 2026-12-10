<?php

namespace App\Services\Nomina\Dto;

use App\Enums\Nomina\CategoriaHora;
use App\Enums\Nomina\ModoCalculo;
use App\Support\Nomina\Horas;

/**
 * Resultado de un día.
 *
 * `unidadesBasicas` y `unidadesCategoria` usan la unidad interna del modo:
 * minutos en exacto y décimas de hora en compatible Excel. Los minutos
 * trabajados se conservan exactos para la grilla y la explicabilidad.
 */
final class DiaLiquidado
{
    public int $unidadesBasicas = 0;

    /** @var array<string, int> */
    public array $unidadesCategoria = [];

    public int $minutosTrabajados = 0;

    /**
     * @param  list<string>  $turnos
     * @param  list<SegmentoDia>  $segmentos
     * @param  list<string>  $novedades
     */
    public function __construct(
        public readonly string $fecha,
        public readonly bool $esDomingo,
        public readonly bool $esFestivo,
        public readonly bool $esDescanso,
        public readonly bool $tieneNovedad,
        public readonly array $turnos = [],
        public readonly array $novedades = [],
        public array $segmentos = [],
    ) {
        foreach (CategoriaHora::valorables() as $categoria) {
            $this->unidadesCategoria[$categoria->value] = 0;
        }
    }

    public function sumarBase(int $unidades): void
    {
        $this->unidadesBasicas += $unidades;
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

    /**
     * Mueve unidades de una categoría extra a otra (ajuste de base).
     * Devuelve las unidades realmente movidas.
     */
    public function moverCategoria(CategoriaHora $desde, ?CategoriaHora $hacia, int $unidades): int
    {
        $disponibles = $this->categoria($desde);
        $mover = min(max(0, $unidades), $disponibles);

        if ($mover === 0) {
            return 0;
        }

        $this->unidadesCategoria[$desde->value] = $disponibles - $mover;

        if ($hacia instanceof CategoriaHora) {
            $this->sumarCategoria($hacia, $mover);
        }

        return $mover;
    }

    public function totalExtras(): int
    {
        $total = 0;

        foreach ([CategoriaHora::Hed, CategoriaHora::Hen, CategoriaHora::Hefd, CategoriaHora::Hefn] as $categoria) {
            $total += $this->categoria($categoria);
        }

        return $total;
    }

    /**
     * Total trabajado = base + extras. Los recargos RN/RFD/RFN son subconjunto
     * de la base y no se suman aparte.
     */
    public function totalTrabajado(): int
    {
        return $this->unidadesBasicas + $this->totalExtras();
    }

    public function convertirADecimas(): void
    {
        $this->unidadesBasicas = Horas::minutosADecimasHalfEven($this->unidadesBasicas);

        foreach (array_keys($this->unidadesCategoria) as $key) {
            $this->unidadesCategoria[$key] = Horas::minutosADecimasHalfEven($this->unidadesCategoria[$key]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(ModoCalculo $modo): array
    {
        $categorias = [];

        foreach (CategoriaHora::valorables() as $categoria) {
            $categorias[$categoria->value] = [
                'unidades' => $this->categoria($categoria),
                'horas' => Horas::formatear($this->categoria($categoria), $modo),
            ];
        }

        return [
            'fecha' => $this->fecha,
            'es_domingo' => $this->esDomingo,
            'es_festivo' => $this->esFestivo,
            'es_descanso' => $this->esDescanso,
            'tiene_novedad' => $this->tieneNovedad,
            'novedades' => $this->novedades,
            'turnos' => $this->turnos,
            'minutos_trabajados' => $this->minutosTrabajados,
            'horas_trabajadas' => Horas::formatear($this->minutosTrabajados, ModoCalculo::Exacto),
            'horas_basicas' => Horas::formatear($this->unidadesBasicas, $modo),
            'horas_total_liquidado' => Horas::formatear($this->totalTrabajado(), $modo),
            'categorias' => $categorias,
            'segmentos' => array_map(
                static fn (SegmentoDia $segmento): array => $segmento->toArray(),
                $this->segmentos,
            ),
        ];
    }
}
