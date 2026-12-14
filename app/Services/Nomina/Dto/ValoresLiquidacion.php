<?php

namespace App\Services\Nomina\Dto;

/**
 * Valores en pesos ya redondeados para presentación y guardado.
 */
final class ValoresLiquidacion
{
    /**
     * @param  array<string, string>  $exactos  Valores intermedios sin redondear
     */
    public function __construct(
        public readonly int $salarioBase,
        public readonly int $salarioQuincena,
        public readonly string $valorHora,
        public readonly int $valorRn,
        public readonly int $valorRfd,
        public readonly int $valorRfn,
        public readonly int $valorHed,
        public readonly int $valorHen,
        public readonly int $valorHefd,
        public readonly int $valorHefn,
        public readonly int $totalRecargos,
        public readonly int $totalExtras,
        public readonly int $tDev,
        public readonly int $auxilio,
        public readonly int $tvf,
        public readonly int $diasNovedad,
        public readonly int $ibc,
        public readonly int $salud,
        public readonly int $pension,
        public readonly int $otrasDeducciones,
        public readonly int $neto,
        // Días con novedad que afectó el salario base (los descuenta de dias_base).
        public readonly int $diasNovedadSalario = 0,
        public readonly array $exactos = [],
    ) {}

    /**
     * @return array<string, int|string|array<string, string>>
     */
    public function toArray(): array
    {
        return [
            'salario_base' => $this->salarioBase,
            'salario_quincena' => $this->salarioQuincena,
            'valor_hora' => $this->valorHora,
            'valor_rn' => $this->valorRn,
            'valor_rfd' => $this->valorRfd,
            'valor_rfn' => $this->valorRfn,
            'valor_hed' => $this->valorHed,
            'valor_hen' => $this->valorHen,
            'valor_hefd' => $this->valorHefd,
            'valor_hefn' => $this->valorHefn,
            'total_recargos' => $this->totalRecargos,
            'total_extras' => $this->totalExtras,
            't_dev' => $this->tDev,
            'auxilio' => $this->auxilio,
            'tvf' => $this->tvf,
            'dias_novedad' => $this->diasNovedad,
            'dias_novedad_salario' => $this->diasNovedadSalario,
            'ibc' => $this->ibc,
            'salud' => $this->salud,
            'pension' => $this->pension,
            'otras_deducciones' => $this->otrasDeducciones,
            'neto' => $this->neto,
            'exactos' => $this->exactos,
        ];
    }
}
