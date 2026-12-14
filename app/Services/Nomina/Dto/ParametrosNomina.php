<?php

namespace App\Services\Nomina\Dto;

use App\Enums\Nomina\CategoriaHora;

/**
 * Parámetros vigentes en una fecha concreta.
 */
final class ParametrosNomina
{
    public function __construct(
        public readonly int $diasBaseQuincena,
        public readonly int $horasBaseSemana1,
        public readonly int $horasBaseSemana2,
        public readonly int $horasBaseSemana3,
        public readonly int $horasBaseSemana4,
        public readonly int $horasBaseDiaSuelto,
        public readonly int $divisorHoras,
        public readonly int $divisorDias,
        public readonly int $nocturnoInicio,
        public readonly int $nocturnoFin,
        public readonly int $smmlv,
        public readonly int $auxilioTransporte,
        public readonly string $pctRn,
        public readonly string $pctRfd,
        public readonly string $pctRfn,
        public readonly string $pctHed,
        public readonly string $pctHen,
        public readonly string $pctHefd,
        public readonly string $pctHefn,
        public readonly string $pctSalud,
        public readonly string $pctPension,
        public readonly string $ibcPisoSmmlv,
        public readonly string $ibcTopeSmmlv,
        public readonly bool $tvfConstitutivoSalario,
        public readonly string $redondeoModo = 'peso',
    ) {}

    public function horasBaseSemana(int $numero): int
    {
        return match ($numero) {
            1 => $this->horasBaseSemana1,
            2 => $this->horasBaseSemana2,
            3 => $this->horasBaseSemana3,
            4 => $this->horasBaseSemana4,
            default => 0,
        };
    }

    public function porcentaje(CategoriaHora $categoria): string
    {
        return match ($categoria) {
            CategoriaHora::Rn => $this->pctRn,
            CategoriaHora::Rfd => $this->pctRfd,
            CategoriaHora::Rfn => $this->pctRfn,
            CategoriaHora::Hed => $this->pctHed,
            CategoriaHora::Hen => $this->pctHen,
            CategoriaHora::Hefd => $this->pctHefd,
            CategoriaHora::Hefn => $this->pctHefn,
            CategoriaHora::Basica => '0',
        };
    }

    public function esNocturno(int $hora): bool
    {
        if ($this->nocturnoInicio === $this->nocturnoFin) {
            return false;
        }

        if ($this->nocturnoInicio < $this->nocturnoFin) {
            return $hora >= $this->nocturnoInicio && $hora < $this->nocturnoFin;
        }

        return $hora >= $this->nocturnoInicio || $hora < $this->nocturnoFin;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'dias_base_quincena' => $this->diasBaseQuincena,
            'horas_base_semana_1' => $this->horasBaseSemana1,
            'horas_base_semana_2' => $this->horasBaseSemana2,
            'horas_base_semana_3' => $this->horasBaseSemana3,
            'horas_base_semana_4' => $this->horasBaseSemana4,
            'horas_base_dia_suelto' => $this->horasBaseDiaSuelto,
            'divisor_horas' => $this->divisorHoras,
            'divisor_dias' => $this->divisorDias,
            'nocturno_inicio' => $this->nocturnoInicio,
            'nocturno_fin' => $this->nocturnoFin,
            'smmlv' => $this->smmlv,
            'auxilio_transporte' => $this->auxilioTransporte,
            'pct_rn' => $this->pctRn,
            'pct_rfd' => $this->pctRfd,
            'pct_rfn' => $this->pctRfn,
            'pct_hed' => $this->pctHed,
            'pct_hen' => $this->pctHen,
            'pct_hefd' => $this->pctHefd,
            'pct_hefn' => $this->pctHefn,
            'pct_salud' => $this->pctSalud,
            'pct_pension' => $this->pctPension,
            'ibc_piso_smmlv' => $this->ibcPisoSmmlv,
            'ibc_tope_smmlv' => $this->ibcTopeSmmlv,
            'tvf_constitutivo_salario' => $this->tvfConstitutivoSalario,
            'redondeo_modo' => $this->redondeoModo,
        ];
    }
}
