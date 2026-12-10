<?php

namespace Database\Seeders;

use App\Models\Nomina\Parametro;
use Illuminate\Database\Seeder;

/**
 * Parámetros de nómina 2026.
 *
 * Los salarios y auxilios corresponden a los valores usados por SJ Seguridad
 * en sus requisiciones. Se pueden ajustar desde el módulo sin recompilar.
 */
class NominaParametrosSeeder extends Seeder
{
    public function run(): void
    {
        Parametro::query()->updateOrCreate(
            ['vigente_desde' => '2026-01-01'],
            [
                'vigente_hasta' => null,
                'dias_base_quincena' => 15,
                'horas_base_semana_1' => 44,
                'horas_base_semana_2' => 44,
                'horas_base_semana_3' => 44,
                'horas_base_semana_4' => 44,
                'horas_base_dia_suelto' => 8,
                'divisor_horas' => 220,
                'divisor_dias' => 30,
                'nocturno_inicio' => 19,
                'nocturno_fin' => 6,
                'smmlv' => 1_750_905,
                'auxilio_transporte' => 249_095,
                'pct_rn' => 35,
                'pct_rfd' => 80,
                'pct_rfn' => 115,
                'pct_hed' => 125,
                'pct_hen' => 175,
                'pct_hefd' => 205,
                'pct_hefn' => 255,
                'pct_salud' => 4,
                'pct_pension' => 4,
                'ibc_piso_smmlv' => 1,
                'ibc_tope_smmlv' => 25,
                'tvf_constitutivo_salario' => true,
                'redondeo_modo' => 'peso',
                'notas' => 'Vigencia base 2026. Ajustar cuando cambie SMMLV o auxilio.',
            ],
        );
    }
}
