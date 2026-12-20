<?php

namespace Database\Seeders;

use App\Models\Nomina\Parametro;
use Illuminate\Database\Seeder;

/**
 * Parámetros de nómina.
 *
 * Los salarios y auxilios corresponden a los valores usados por SJ Seguridad
 * en sus requisiciones. Se pueden ajustar desde el módulo sin recompilar.
 *
 * La vigencia base usa la jornada de 44 h semanales (divisor 220). Desde el
 * 1 de diciembre de 2026 rige la jornada de 42 h (divisor 210, recargos
 * festivos de 90/125 %), que se administra desde el módulo; mantener ambas
 * vigencias aquí evita que una instalación nueva quede con parámetros viejos.
 */
class NominaParametrosSeeder extends Seeder
{
    public function run(): void
    {
        Parametro::query()->updateOrCreate(
            ['vigente_desde' => '2026-01-01'],
            [
                'vigente_hasta' => '2026-11-30',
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
                'notas' => 'Vigencia base 2026 con jornada de 44 h. Ajustar cuando cambie SMMLV o auxilio.',
            ],
        );

        // Jornada de 42 h semanales: reduce el divisor a 210 y sube los
        // recargos festivos (RFD 90 %, RFN 125 %, HEFD 215 %, HEFN 265 %).
        Parametro::query()->updateOrCreate(
            ['vigente_desde' => '2026-12-01'],
            [
                'vigente_hasta' => null,
                'dias_base_quincena' => 15,
                'horas_base_semana_1' => 42,
                'horas_base_semana_2' => 42,
                'horas_base_semana_3' => 42,
                'horas_base_semana_4' => 42,
                'horas_base_dia_suelto' => 8,
                'divisor_horas' => 210,
                'divisor_dias' => 30,
                'nocturno_inicio' => 19,
                'nocturno_fin' => 6,
                'smmlv' => 1_750_905,
                'auxilio_transporte' => 249_095,
                'pct_rn' => 35,
                'pct_rfd' => 90,
                'pct_rfn' => 125,
                'pct_hed' => 125,
                'pct_hen' => 175,
                'pct_hefd' => 215,
                'pct_hefn' => 265,
                'pct_salud' => 4,
                'pct_pension' => 4,
                'ibc_piso_smmlv' => 1,
                'ibc_tope_smmlv' => 25,
                'tvf_constitutivo_salario' => true,
                'redondeo_modo' => 'peso',
                'notas' => 'Jornada de 42 h semanales vigente desde diciembre de 2026.',
            ],
        );
    }
}
