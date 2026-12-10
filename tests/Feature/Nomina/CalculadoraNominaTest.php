<?php

namespace Tests\Feature\Nomina;

use App\Models\Nomina\Empleado;
use App\Models\Nomina\Liquidacion;
use App\Models\Nomina\Turno;
use App\Models\User;
use Database\Seeders\NominaEmpleadoPruebaSeeder;
use Database\Seeders\NominaFestivosSeeder;
use Database\Seeders\NominaParametrosSeeder;
use Database\Seeders\NominaTiposNovedadSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CalculadoraNominaTest extends TestCase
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
    public function usuario_sin_permiso_no_puede_entrar_al_modulo(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('nomina.calculadora.index'))
            ->assertForbidden();
    }

    #[Test]
    public function usuario_con_permiso_calcula_y_guarda_las_dos_quincenas(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        $respuesta = $this->actingAs($user)->post(route('nomina.calculadora.calcular'), [
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'modo' => 'exacto',
            'tvf_primera' => 0,
            'tvf_segunda' => 0,
            'guardar' => 1,
        ]);

        $respuesta->assertOk();
        $respuesta->assertSee('Quincena 1');
        $respuesta->assertSee('Quincena 2');

        $this->assertDatabaseCount('nomina_liquidaciones', 2);
        $this->assertDatabaseHas('nomina_liquidaciones', [
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'quincena' => 1,
            'tipo_uso' => 'validacion',
        ]);

        $this->assertSame(2, Liquidacion::query()->where('empleado_id', $empleado->id)->count());
    }

    #[Test]
    public function el_turno_de_ano_nuevo_guarda_minutos_rn_rfd_y_rfn(): void
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        Turno::query()->create([
            'empleado_id' => $empleado->id,
            'fecha' => '2026-01-01',
            'orden' => 1,
            'entrada' => '18:00',
            'salida' => '06:00',
        ]);

        $this->actingAs($user)->post(route('nomina.calculadora.calcular'), [
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'modo' => 'exacto',
            'guardar' => 1,
        ])->assertOk();

        $quincena = Liquidacion::query()
            ->where('empleado_id', $empleado->id)
            ->where('quincena', 1)
            ->firstOrFail();

        $this->assertSame(360, $quincena->horas_rn);
        $this->assertSame(60, $quincena->horas_rfd);
        $this->assertSame(300, $quincena->horas_rfn);
    }
}
