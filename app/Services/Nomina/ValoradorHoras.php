<?php

namespace App\Services\Nomina;

use App\Enums\Nomina\CategoriaHora;
use App\Enums\Nomina\ModoCalculo;
use App\Enums\Nomina\Quincena;
use App\Services\Nomina\Dto\EmpleadoNomina;
use App\Services\Nomina\Dto\ParametrosNomina;
use App\Services\Nomina\Dto\ResumenCategorias;
use App\Services\Nomina\Dto\ValoresLiquidacion;
use App\Support\Nomina\Decimal;
use App\Support\Nomina\Horas;

/**
 * Convierte horas clasificadas a pesos.
 *
 * El salario base ya remunera la jornada ordinaria; por eso los recargos
 * (RN, RFD, RFN) se pagan solo como porcentaje adicional. Las horas extras
 * (HED, HEN, HEFD, HEFN) se pagan completas porque no están cubiertas por el
 * salario. Los valores se redondean a peso al final.
 */
final class ValoradorHoras
{
    public function valorar(
        ResumenCategorias $resumen,
        EmpleadoNomina $empleado,
        ParametrosNomina $parametros,
        ModoCalculo $modo,
        int $tvf,
        int $diasNovedad,
        Quincena $quincena,
        int $diasNovedadSalario = 0,
    ): ValoresLiquidacion {
        $valorHora = Decimal::div((string) $empleado->salario, (string) $parametros->divisorHoras);

        $exactos = [];
        $valores = [];

        foreach (CategoriaHora::valorables() as $categoria) {
            $horas = Horas::aHoras($resumen->categoria($categoria), $modo);
            $exacto = Decimal::percent(Decimal::mul($valorHora, $horas), $parametros->porcentaje($categoria));
            $exactos[$categoria->value] = $exacto;
            $valores[$categoria->value] = Decimal::toIntHalfUp($exacto);
        }

        $totalRecargos = $valores[CategoriaHora::Rn->value]
            + $valores[CategoriaHora::Rfd->value]
            + $valores[CategoriaHora::Rfn->value];

        $totalExtras = $valores[CategoriaHora::Hed->value]
            + $valores[CategoriaHora::Hen->value]
            + $valores[CategoriaHora::Hefd->value]
            + $valores[CategoriaHora::Hefn->value];

        // Los días con novedad que afecta salario no se pagan como base fija.
        $diasSalarioPagados = max(0, $parametros->diasBaseQuincena - $diasNovedadSalario);

        $salarioQuincena = Decimal::toIntHalfUp(
            Decimal::div(
                Decimal::mul((string) $empleado->salario, (string) $diasSalarioPagados),
                (string) $parametros->divisorDias,
            ),
        );

        $tvfConstitutivo = $parametros->tvfConstitutivoSalario ? $tvf : 0;
        $tvfNoConstitutivo = $parametros->tvfConstitutivoSalario ? 0 : $tvf;

        $tDev = $salarioQuincena + $totalRecargos + $totalExtras + $tvfConstitutivo;

        $auxilio = $this->auxilioTransporte($empleado, $parametros, $diasNovedad);
        $otrasDeducciones = $this->otrasDeducciones($empleado, $modo, $quincena);

        // El IBC incluye salario, recargos y horas extras; excluye siempre el
        // TVF, aunque el parámetro lo marque como constitutivo de salario.
        $baseIbc = $salarioQuincena + $totalRecargos + $totalExtras;
        $ibc = $this->ibc($baseIbc, $parametros);

        $salud = Decimal::toIntHalfUp(Decimal::percent((string) $ibc, $parametros->pctSalud));
        $pension = Decimal::toIntHalfUp(Decimal::percent((string) $ibc, $parametros->pctPension));

        $neto = $tDev + $tvfNoConstitutivo + $auxilio - $salud - $pension - $otrasDeducciones;

        $exactos['salario_quincena'] = Decimal::div(
            Decimal::mul((string) $empleado->salario, (string) $diasSalarioPagados),
            (string) $parametros->divisorDias,
        );
        $exactos['auxilio'] = Decimal::div(
            Decimal::mul((string) $parametros->auxilioTransporte, (string) $this->diasAuxilio($parametros, $diasNovedad)),
            (string) $parametros->divisorDias,
        );
        $exactos['ibc'] = (string) $ibc;
        $exactos['t_dev'] = (string) $tDev;

        return new ValoresLiquidacion(
            salarioBase: $empleado->salario,
            salarioQuincena: $salarioQuincena,
            valorHora: Decimal::roundHalfUp($valorHora, 2),
            valorRn: $valores[CategoriaHora::Rn->value],
            valorRfd: $valores[CategoriaHora::Rfd->value],
            valorRfn: $valores[CategoriaHora::Rfn->value],
            valorHed: $valores[CategoriaHora::Hed->value],
            valorHen: $valores[CategoriaHora::Hen->value],
            valorHefd: $valores[CategoriaHora::Hefd->value],
            valorHefn: $valores[CategoriaHora::Hefn->value],
            totalRecargos: $totalRecargos,
            totalExtras: $totalExtras,
            tDev: $tDev,
            auxilio: $auxilio,
            tvf: $tvf,
            diasNovedad: $diasNovedad,
            ibc: $ibc,
            salud: $salud,
            pension: $pension,
            otrasDeducciones: $otrasDeducciones,
            neto: $neto,
            diasNovedadSalario: $diasNovedadSalario,
            exactos: $exactos,
        );
    }

    private function auxilioTransporte(EmpleadoNomina $empleado, ParametrosNomina $parametros, int $diasNovedad): int
    {
        $tope = Decimal::mul((string) $parametros->smmlv, '2');

        if (Decimal::compare((string) $empleado->salario, $tope) > 0) {
            return 0;
        }

        return Decimal::toIntHalfUp(
            Decimal::div(
                Decimal::mul((string) $parametros->auxilioTransporte, (string) $this->diasAuxilio($parametros, $diasNovedad)),
                (string) $parametros->divisorDias,
            ),
        );
    }

    private function diasAuxilio(ParametrosNomina $parametros, int $diasNovedad): int
    {
        return max(0, $parametros->diasBaseQuincena - $diasNovedad);
    }

    private function otrasDeducciones(EmpleadoNomina $empleado, ModoCalculo $modo, Quincena $quincena): int
    {
        if ($modo->esCompatible() && $quincena === Quincena::Segunda) {
            return 0;
        }

        return max(0, $empleado->deduccionesFijasQuincena);
    }

    private function ibc(int $tDev, ParametrosNomina $parametros): int
    {
        // `ibc_piso_smmlv` / `ibc_tope_smmlv` se guardan como múltiplos del
        // SMMLV (1 y 25), no como porcentaje. Antes se aplicaban con percent()
        // y el tope real quedaba en 25% de un SMMLV, topando casi todas las
        // liquidaciones en el mismo IBC.
        $piso = Decimal::div(
            Decimal::mul(
                Decimal::mul((string) $parametros->smmlv, $parametros->ibcPisoSmmlv),
                (string) $parametros->diasBaseQuincena,
            ),
            (string) $parametros->divisorDias,
        );

        $tope = Decimal::div(
            Decimal::mul(
                Decimal::mul((string) $parametros->smmlv, $parametros->ibcTopeSmmlv),
                (string) $parametros->diasBaseQuincena,
            ),
            (string) $parametros->divisorDias,
        );

        $ibc = Decimal::max((string) $tDev, $piso);
        $ibc = Decimal::min($ibc, $tope);

        return Decimal::toIntHalfUp($ibc);
    }
}
