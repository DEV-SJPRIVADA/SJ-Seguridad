<?php

namespace Database\Seeders;

use App\Models\Nomina\Empleado;
use App\Models\Nomina\EmpleadoSalario;
use Illuminate\Database\Seeder;

/**
 * Empleado de prueba alineado con el caso de aceptación del Excel.
 *
 * La cédula es ficticia y el salario corresponde al SMMLV 2026 usado por la
 * empresa. Sirve para que el módulo se pueda probar sin cargar la ficha real.
 */
class NominaEmpleadoPruebaSeeder extends Seeder
{
    public function run(): void
    {
        $empleado = Empleado::query()->updateOrCreate(
            ['cedula' => '1089000028-PRUEBA'],
            [
                'nombre' => 'EMPLEADO DE PRUEBA',
                'activo' => true,
                'notas' => 'Registro creado para validar el motor de nómina. No corresponde a una persona real.',
            ],
        );

        EmpleadoSalario::query()->updateOrCreate(
            ['empleado_id' => $empleado->id, 'vigente_desde' => '2026-01-01'],
            [
                'salario' => 1_750_905,
                'deducciones_fijas_quincena' => 0,
                'vigente_hasta' => null,
            ],
        );
    }
}
