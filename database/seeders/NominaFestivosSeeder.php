<?php

namespace Database\Seeders;

use App\Models\Nomina\Festivo;
use App\Support\ColombiaHolidays;
use Illuminate\Database\Seeder;

/**
 * Festivos nacionales de Colombia 2025-2027.
 *
 * Se generan con el mismo cálculo que usa el resto del sistema y quedan
 * editables en la tabla `nomina_festivos`.
 */
class NominaFestivosSeeder extends Seeder
{
    public function run(): void
    {
        $desde = 2025;
        $hasta = 2027;

        $fechas = app(ColombiaHolidays::class)->isoDatesForYears($desde, $hasta);

        foreach ($fechas as $iso) {
            Festivo::query()->updateOrCreate(
                ['fecha' => $iso],
                [
                    'anio' => (int) substr($iso, 0, 4),
                    'nombre' => 'Festivo nacional',
                    'es_generado' => true,
                ],
            );
        }
    }
}
