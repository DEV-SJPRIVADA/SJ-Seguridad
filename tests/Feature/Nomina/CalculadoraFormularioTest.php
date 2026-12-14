<?php

namespace Tests\Feature\Nomina;

use App\Models\Nomina\Empleado;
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
 * Regresión del error de formulario en nomina/calculadora al elegir
 * «Programación completa»: el mensaje salía como «validation.required» y el
 * campo con el error quedaba oculto porque la vista volvía a «Un empleado».
 */
class CalculadoraFormularioTest extends TestCase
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
    public function el_mensaje_de_error_esta_en_espanol_y_no_es_la_clave_cruda(): void
    {
        $respuesta = $this->actingAs($this->admin())
            ->from(route('nomina.calculadora.index'))
            ->post(route('nomina.calculadora.calcular'), [
                'tipo_liquidacion' => 'programacion',
                'anio' => 2026,
                'mes' => 1,
                'modo' => 'exacto',
            ]);

        $respuesta->assertRedirect(route('nomina.calculadora.index'));
        $respuesta->assertSessionHasErrors('programacion_id');
        $this->assertSame(
            'Seleccione la programación que desea liquidar.',
            session('errors')->first('programacion_id'),
        );

        // La vista no debe mostrar la clave de traducción sin resolver.
        $this->actingAs($this->admin())
            ->from(route('nomina.calculadora.index'))
            ->followingRedirects()
            ->post(route('nomina.calculadora.calcular'), [
                'tipo_liquidacion' => 'programacion',
                'anio' => 2026,
                'mes' => 1,
                'modo' => 'exacto',
            ])
            ->assertOk()
            ->assertSee('Seleccione la programación que desea liquidar.')
            ->assertDontSee('validation.required');
    }

    #[Test]
    public function tras_el_error_el_formulario_sigue_en_modo_programacion(): void
    {
        $respuesta = $this->actingAs($this->admin())
            ->from(route('nomina.calculadora.index'))
            ->followingRedirects()
            ->post(route('nomina.calculadora.calcular'), [
                'tipo_liquidacion' => 'programacion',
                'anio' => 2026,
                'mes' => 1,
                'modo' => 'exacto',
            ]);

        $respuesta->assertOk();
        $entrada = $respuesta->viewData('entrada');

        // El selector debe conservar «programacion» para que el campo visible
        // sea el que tiene el error.
        $this->assertSame('programacion', $entrada['tipo_liquidacion']);
        // Y no debe forzar un empleado cuando se liquida por programación.
        $this->assertNull($entrada['empleado_id']);
    }

    #[Test]
    public function liquida_la_programacion_seleccionada_del_periodo(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        $programacion = ProgramacionTurno::query()->create([
            'nombre' => 'GRUPO NORTE',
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

        $this->actingAs($this->admin())
            ->post(route('nomina.calculadora.calcular'), [
                'tipo_liquidacion' => 'programacion',
                'programacion_id' => $programacion->id,
                'anio' => 2026,
                'mes' => 1,
                'modo' => 'exacto',
                'guardar' => 1,
            ])
            ->assertOk()
            ->assertSee('Neto del grupo')
            ->assertSee('GRUPO NORTE')
            ->assertViewHas('lote');
    }

    #[Test]
    public function avisa_cuando_la_programacion_no_es_del_periodo_elegido(): void
    {
        $programacion = ProgramacionTurno::query()->create([
            'nombre' => 'GRUPO NORTE',
            'anio' => 2026,
            'mes' => 1,
        ]);

        $this->actingAs($this->admin())
            ->from(route('nomina.calculadora.index'))
            ->post(route('nomina.calculadora.calcular'), [
                'tipo_liquidacion' => 'programacion',
                'programacion_id' => $programacion->id,
                'anio' => 2026,
                'mes' => 2,
                'modo' => 'exacto',
            ])
            ->assertSessionHasErrors('programacion_id');

        $this->assertSame(
            'La programación no pertenece al periodo seleccionado.',
            session('errors')->first('programacion_id'),
        );
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        return $user;
    }
}
