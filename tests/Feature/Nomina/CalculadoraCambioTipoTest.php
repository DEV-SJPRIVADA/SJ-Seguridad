<?php

namespace Tests\Feature\Nomina;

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
 * El selector «Liquidar» debe alternar los bloques Empleado / Programación.
 *
 * El `x-on:change` vive dentro del ámbito Alpine del propio selector, así que
 * una asignación directa (`tipo = ...`) no llega al formulario. El selector
 * emite un evento y el formulario lo escucha.
 */
class CalculadoraCambioTipoTest extends TestCase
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
    public function el_selector_de_tipo_emite_un_evento_que_el_formulario_escucha(): void
    {
        $respuesta = $this->actingAs($this->admin())
            ->get(route('nomina.calculadora.index'));

        $respuesta->assertOk();

        // El formulario escucha el evento que emite el selector.
        $respuesta->assertSee('x-on:nomina-tipo.window="cambiarTipo(', false);
        // El selector lo emite al cambiar.
        $respuesta->assertSee("dispatch('nomina-tipo'", false);

        // La asignación directa ya no existe (no funcionaba por el ámbito Alpine).
        $respuesta->assertDontSee('x-on:change="tipo =', false);
    }

    #[Test]
    public function los_bloques_de_empleado_y_programacion_estan_condicionados_al_tipo(): void
    {
        $respuesta = $this->actingAs($this->admin())
            ->get(route('nomina.calculadora.index'));

        $respuesta->assertOk();

        // Ambos bloques existen y se muestran según `tipo`.
        $respuesta->assertSee("x-show=\"tipo === 'empleado'\"", false);
        $respuesta->assertSee("x-show=\"tipo === 'programacion'\"", false);

        // Y existen los dos selectores con sus nombres.
        $respuesta->assertSee('id="empleado_id"', false);
        $respuesta->assertSee('id="programacion_id"', false);
    }

    #[Test]
    public function al_elegir_programacion_el_formulario_ajusta_el_periodo(): void
    {
        $respuesta = $this->actingAs($this->admin())
            ->get(route('nomina.calculadora.index'));

        $respuesta->assertOk();

        // El formulario escucha la selección y dispone del mapa de periodos.
        $respuesta->assertSee('x-on:nomina-programacion.window="alElegirProgramacion(', false);
        $respuesta->assertSee('periodos:', false);
        $respuesta->assertSee("dispatch('nomina-programacion'", false);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        return $user;
    }
}
