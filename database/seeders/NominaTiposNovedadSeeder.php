<?php

namespace Database\Seeders;

use App\Models\Nomina\TipoNovedad;
use Illuminate\Database\Seeder;

/**
 * Tipos de novedad iniciales.
 *
 * `descuenta_auxilio` define si el día reduce el auxilio de transporte. Los
 * tipos que no lo descuentan se pueden ajustar desde el módulo.
 */
class NominaTiposNovedadSeeder extends Seeder
{
    public function run(): void
    {
        $tipos = [
            ['codigo' => 'INCAPACIDAD', 'nombre' => 'Incapacidad', 'descuenta_auxilio' => true, 'orden' => 10],
            ['codigo' => 'VACACIONES', 'nombre' => 'Vacaciones', 'descuenta_auxilio' => true, 'orden' => 20],
            ['codigo' => 'LICENCIA', 'nombre' => 'Licencia', 'descuenta_auxilio' => true, 'orden' => 30],
            ['codigo' => 'PERMISO', 'nombre' => 'Permiso', 'descuenta_auxilio' => true, 'orden' => 40],
            ['codigo' => 'AUSENCIA', 'nombre' => 'Ausencia', 'descuenta_auxilio' => true, 'orden' => 50],
            ['codigo' => 'SUSPENSION', 'nombre' => 'Suspensión', 'descuenta_auxilio' => true, 'orden' => 60],
            ['codigo' => 'COMISION', 'nombre' => 'Comisión', 'descuenta_auxilio' => false, 'orden' => 70],
            ['codigo' => 'CAPACITACION', 'nombre' => 'Capacitación', 'descuenta_auxilio' => false, 'orden' => 80],
        ];

        foreach ($tipos as $tipo) {
            TipoNovedad::query()->updateOrCreate(
                ['codigo' => $tipo['codigo']],
                [
                    'nombre' => $tipo['nombre'],
                    'descuenta_auxilio' => $tipo['descuenta_auxilio'],
                    'afecta_salario' => false,
                    'afecta_base_horas' => false,
                    'activo' => true,
                    'orden' => $tipo['orden'],
                ],
            );
        }
    }
}
