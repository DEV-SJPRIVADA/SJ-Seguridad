<?php

namespace Tests\Feature\Nomina;

use App\Models\Nomina\Empleado;
use App\Models\Nomina\EmpleadoSalario;
use App\Models\Nomina\ProgramacionTurno;
use App\Models\Nomina\TurnoProgramacion;
use App\Models\User;
use Database\Seeders\NominaEmpleadoPruebaSeeder;
use Database\Seeders\NominaFestivosSeeder;
use Database\Seeders\NominaParametrosSeeder;
use Database\Seeders\NominaTiposNovedadSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Salario con vigencia parcial dentro del periodo.
 *
 * Antes, un ingreso a mitad de mes (salario con `vigente_desde` posterior al
 * día 1) se rechazaba como «no tiene salario vigente para el periodo», aunque
 * el registro sí existiera. Ahora se liquida prorrateando los días no cubiertos.
 */
class SalarioVigenciaParcialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleAndPermissionSeeder::class,
            NominaParametrosSeeder::class,
            NominaFestivosSeeder::class,
            NominaTiposNovedadSeeder::class,
            NominaEmpleadoPruebaSeeder::class,
        ]);
    }

    #[Test]
    public function liquida_un_empleado_que_ingreso_a_mitad_de_mes(): void
    {
        $empleado = $this->empleadoConSalarioDesde('2026-12-10');

        $respuesta = $this->actingAs($this->admin())
            ->post(route('nomina.calculadora.calcular'), [
                'tipo_liquidacion' => 'empleado',
                'empleado_id' => $empleado->id,
                'anio' => 2026,
                'mes' => 12,
                'modo' => 'exacto',
            ]);

        $respuesta->assertOk();
        $resultado = $respuesta->viewData('resultado');

        $this->assertNotNull($resultado);
        // No se rechaza: el salario existe y cubre parte del periodo.
        $this->assertGreaterThan(0, $resultado->netoTotal);

        // Q1 paga 6 de 15 días: 1.750.905 * 6 / 30.
        $this->assertSame(350_181, $resultado->primera->valores->salarioQuincena);

        // Q2 está completa porque la vigencia ya cubría todo el periodo.
        $this->assertSame(875_453, $resultado->segunda->valores->salarioQuincena);
    }

    #[Test]
    public function advierte_los_dias_del_periodo_sin_salario_vigente(): void
    {
        $empleado = $this->empleadoConSalarioDesde('2026-12-10');

        $respuesta = $this->actingAs($this->admin())
            ->post(route('nomina.calculadora.calcular'), [
                'tipo_liquidacion' => 'empleado',
                'empleado_id' => $empleado->id,
                'anio' => 2026,
                'mes' => 12,
                'modo' => 'exacto',
            ]);

        $respuesta->assertOk();
        $resultado = $respuesta->viewData('resultado');

        $advertencias = $resultado->primera->advertencias;
        $this->assertNotEmpty($advertencias);
        $this->assertStringContainsString('salario no estaba vigente', $advertencias[0]);
        $this->assertStringContainsString('2026-12-01', $advertencias[0]);

        // La segunda quincena no tiene días sin salario.
        $this->assertSame([], $resultado->segunda->advertencias);
    }

    #[Test]
    public function liquida_todos_los_empleados_de_la_programacion_aunque_ingresaran_a_mitad_de_mes(): void
    {
        $programacion = ProgramacionTurno::query()->create([
            'nombre' => 'GENERAL',
            'anio' => 2026,
            'mes' => 12,
        ]);

        foreach (['2026-12-10', '2026-12-15'] as $indice => $desde) {
            $empleado = $this->empleadoConSalarioDesde($desde, '10890000'.(30 + $indice));

            TurnoProgramacion::query()->create([
                'empleado_id' => $empleado->id,
                'programacion_id' => $programacion->id,
                'anio' => 2026,
                'mes' => 12,
                'orden' => $indice + 1,
            ]);
        }

        $respuesta = $this->actingAs($this->admin())
            ->post(route('nomina.calculadora.calcular'), [
                'tipo_liquidacion' => 'programacion',
                'programacion_id' => $programacion->id,
                'anio' => 2026,
                'mes' => 12,
                'modo' => 'exacto',
            ]);

        $respuesta->assertOk();
        $lote = $respuesta->viewData('lote');

        // Ninguno se omite: ambos tienen salario que cubre parte del periodo.
        $this->assertSame(2, $lote['calculados']);
        $this->assertSame([], $lote['omitidos']);
    }

    #[Test]
    public function sigue_rechazando_al_empleado_sin_ningun_salario(): void
    {
        $empleado = Empleado::query()->create([
            'cedula' => '99999999',
            'nombre' => 'SIN SALARIO',
            'activo' => true,
        ]);

        $respuesta = $this->actingAs($this->admin())
            ->from(route('nomina.calculadora.index'))
            ->post(route('nomina.calculadora.calcular'), [
                'tipo_liquidacion' => 'empleado',
                'empleado_id' => $empleado->id,
                'anio' => 2026,
                'mes' => 12,
                'modo' => 'exacto',
            ]);

        $respuesta->assertSessionHasErrors('calculo');
        $this->assertStringContainsString(
            'no tiene salario vigente',
            session('errors')->first('calculo'),
        );
    }

    /**
     * Empleado activo con un único salario que empieza en la fecha indicada.
     */
    private function empleadoConSalarioDesde(string $desde, string $cedula = '1089000029'): Empleado
    {
        $empleado = Empleado::query()->create([
            'cedula' => $cedula,
            'nombre' => 'EMPLEADO INGRESO '.$desde,
            'activo' => true,
        ]);

        EmpleadoSalario::query()->create([
            'empleado_id' => $empleado->id,
            'salario' => 1_750_905,
            'deducciones_fijas_quincena' => 0,
            'vigente_desde' => $desde,
            'vigente_hasta' => null,
        ]);

        return $empleado;
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        return $user;
    }
}
