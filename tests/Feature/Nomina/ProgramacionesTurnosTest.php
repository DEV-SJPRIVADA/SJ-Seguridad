<?php

namespace Tests\Feature\Nomina;

use App\Models\Nomina\Empleado;
use App\Models\Nomina\Liquidacion;
use App\Models\Nomina\ProgramacionTurno;
use App\Models\Nomina\Turno;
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
 * Programaciones con nombre por mes y liquidación en bloque desde la calculadora.
 */
class ProgramacionesTurnosTest extends TestCase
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
    public function crea_una_programacion_con_nombre_en_el_mes(): void
    {
        $this->actingAs($this->admin())
            ->post(route('nomina.programaciones.store'), [
                'nombre' => 'grupo norte',
                'notas' => 'turnos rotativos',
                'anio' => 2026,
                'mes' => 1,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('nomina_programaciones', [
            'nombre' => 'GRUPO NORTE',
            'anio' => 2026,
            'mes' => 1,
            'notas' => 'TURNOS ROTATIVOS',
        ]);
    }

    #[Test]
    public function rechaza_un_nombre_repetido_en_el_mismo_mes(): void
    {
        ProgramacionTurno::query()->create([
            'nombre' => 'GRUPO NORTE',
            'anio' => 2026,
            'mes' => 1,
        ]);

        $this->actingAs($this->admin())
            ->post(route('nomina.programaciones.store'), [
                'nombre' => 'GRUPO NORTE',
                'anio' => 2026,
                'mes' => 1,
            ])
            ->assertSessionHasErrors('nombre');
    }

    #[Test]
    public function un_empleado_solo_pertenece_a_una_programacion_por_mes(): void
    {
        $empleado = $this->empleadoPrueba();

        $grupoA = ProgramacionTurno::query()->create(['nombre' => 'GRUPO A', 'anio' => 2026, 'mes' => 1]);
        $grupoB = ProgramacionTurno::query()->create(['nombre' => 'GRUPO B', 'anio' => 2026, 'mes' => 1]);

        $this->actingAs($this->admin())
            ->post(route('nomina.turnos.programar'), [
                'empleado_ids' => [$empleado->id],
                'anio' => 2026,
                'mes' => 1,
                'programacion_id' => $grupoA->id,
            ])
            ->assertRedirect();

        $this->actingAs($this->admin())
            ->post(route('nomina.turnos.programar'), [
                'empleado_ids' => [$empleado->id],
                'anio' => 2026,
                'mes' => 1,
                'programacion_id' => $grupoB->id,
            ])
            ->assertRedirect();

        $this->assertSame(1, TurnoProgramacion::query()->count());
        $this->assertDatabaseHas('nomina_turnos_programacion', [
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'programacion_id' => $grupoB->id,
        ]);
    }

    #[Test]
    public function eliminar_la_programacion_borra_sus_turnos_del_mes(): void
    {
        $empleado = $this->empleadoPrueba();

        $programacion = ProgramacionTurno::query()->create([
            'nombre' => 'GRUPO A',
            'anio' => 2026,
            'mes' => 1,
        ]);

        TurnoProgramacion::query()->create([
            'empleado_id' => $empleado->id,
            'programacion_id' => $programacion->id,
            'anio' => 2026,
            'mes' => 1,
            'orden' => 1,
        ]);

        Turno::query()->create([
            'empleado_id' => $empleado->id,
            'fecha' => '2026-01-05',
            'orden' => 1,
            'entrada' => '06:00',
            'salida' => '14:00',
        ]);

        // Turno en otro mes: no debe borrarse.
        Turno::query()->create([
            'empleado_id' => $empleado->id,
            'fecha' => '2026-02-05',
            'orden' => 1,
            'entrada' => '06:00',
            'salida' => '14:00',
        ]);

        $this->actingAs($this->admin())
            ->delete(route('nomina.programaciones.destroy', $programacion))
            ->assertRedirect();

        $this->assertSame(0, TurnoProgramacion::query()->count());
        $this->assertSame(0, Turno::query()->whereDate('fecha', '2026-01-05')->count());
        $this->assertSame(1, Turno::query()->whereDate('fecha', '2026-02-05')->count());
    }

    #[Test]
    public function liquida_la_programacion_completa_y_guarda_el_historico(): void
    {
        $user = $this->admin();
        $empleado = $this->empleadoPrueba();

        $programacion = ProgramacionTurno::query()->create([
            'nombre' => 'GRUPO A',
            'anio' => 2026,
            'mes' => 1,
        ]);

        TurnoProgramacion::query()->create([
            'empleado_id' => $empleado->id,
            'programacion_id' => $programacion->id,
            'anio' => 2026,
            'mes' => 1,
            'orden' => 1,
        ]);

        $respuesta = $this->actingAs($user)->post(route('nomina.calculadora.calcular'), [
            'tipo_liquidacion' => 'programacion',
            'programacion_id' => $programacion->id,
            'anio' => 2026,
            'mes' => 1,
            'modo' => 'exacto',
            'guardar' => 1,
        ]);

        $respuesta->assertOk();
        $respuesta->assertSee('Neto del grupo');
        $respuesta->assertSee('GRUPO A');
        $respuesta->assertSee($empleado->nombre);

        // Sin turnos capturados igual se liquida: dos quincenas guardadas.
        $this->assertSame(2, Liquidacion::query()->where('empleado_id', $empleado->id)->count());
        $this->assertDatabaseHas('nomina_liquidaciones', [
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'quincena' => 1,
            'programacion_id' => $programacion->id,
            'programacion_nombre' => 'GRUPO A',
        ]);
    }

    #[Test]
    public function liquida_sin_guardar_cuando_no_se_marca_el_historico(): void
    {
        $user = $this->admin();
        $empleado = $this->empleadoPrueba();

        $programacion = ProgramacionTurno::query()->create([
            'nombre' => 'GRUPO A',
            'anio' => 2026,
            'mes' => 1,
        ]);

        TurnoProgramacion::query()->create([
            'empleado_id' => $empleado->id,
            'programacion_id' => $programacion->id,
            'anio' => 2026,
            'mes' => 1,
            'orden' => 1,
        ]);

        $this->actingAs($user)->post(route('nomina.calculadora.calcular'), [
            'tipo_liquidacion' => 'programacion',
            'programacion_id' => $programacion->id,
            'anio' => 2026,
            'mes' => 1,
            'modo' => 'exacto',
        ])->assertOk();

        $this->assertSame(0, Liquidacion::query()->count());
    }

    #[Test]
    public function omite_empleados_sin_salario_y_guarda_solo_los_calculados(): void
    {
        $empleado = $this->empleadoPrueba();

        $sinSalario = Empleado::query()->create([
            'cedula' => '99999999',
            'nombre' => 'EMPLEADO SIN SALARIO',
            'activo' => true,
        ]);

        $programacion = ProgramacionTurno::query()->create([
            'nombre' => 'GRUPO MIXTO',
            'anio' => 2026,
            'mes' => 1,
        ]);

        foreach ([$empleado, $sinSalario] as $indice => $persona) {
            TurnoProgramacion::query()->create([
                'empleado_id' => $persona->id,
                'programacion_id' => $programacion->id,
                'anio' => 2026,
                'mes' => 1,
                'orden' => $indice + 1,
            ]);
        }

        $respuesta = $this->actingAs($this->admin())->post(route('nomina.calculadora.calcular'), [
            'tipo_liquidacion' => 'programacion',
            'programacion_id' => $programacion->id,
            'anio' => 2026,
            'mes' => 1,
            'modo' => 'exacto',
            'guardar' => 1,
        ]);

        $respuesta->assertOk();
        $respuesta->assertSee('Se omitieron 1 empleado');
        $respuesta->assertSee('EMPLEADO SIN SALARIO');

        // Solo el empleado con salario vigente queda en el histórico.
        $this->assertSame(2, Liquidacion::query()->count());
        $this->assertSame(0, Liquidacion::query()->where('empleado_id', $sinSalario->id)->count());
    }

    #[Test]
    public function un_usuario_sin_permiso_de_calculo_no_gestiona_programaciones(): void
    {
        $soloConsulta = User::factory()->create();
        $soloConsulta->givePermissionTo('nomina.view');

        $this->actingAs($soloConsulta)
            ->post(route('nomina.programaciones.store'), [
                'nombre' => 'GRUPO A',
                'anio' => 2026,
                'mes' => 1,
            ])
            ->assertForbidden();

        $this->assertSame(0, ProgramacionTurno::query()->count());
    }

    private function empleadoPrueba(): Empleado
    {
        return Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        return $user;
    }
}
