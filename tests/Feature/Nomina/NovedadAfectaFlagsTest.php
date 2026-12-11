<?php

namespace Tests\Feature\Nomina;

use App\Models\Nomina\Empleado;
use App\Models\Nomina\Novedad;
use App\Models\Nomina\TipoNovedad;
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
 * La novedad guarda una copia de las banderas del tipo en el momento de
 * registrarla, para que un cambio posterior en el catálogo no altere el pasado.
 */
class NovedadAfectaFlagsTest extends TestCase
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
    public function copia_las_banderas_del_tipo_al_registrar_la_novedad(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        $tipo = TipoNovedad::query()->where('codigo', 'AUSENCIA')->firstOrFail();
        $tipo->update(['afecta_salario' => true, 'afecta_base_horas' => true]);

        $this->actingAs($this->admin())
            ->post(route('nomina.novedades.store'), [
                'empleado_id' => $empleado->id,
                'tipo_novedad_id' => $tipo->id,
                'fecha_desde' => '2026-01-05',
                'fecha_hasta' => '2026-01-06',
            ])
            ->assertRedirect();

        $novedades = Novedad::query()->where('empleado_id', $empleado->id)->orderBy('fecha')->get();

        $this->assertCount(2, $novedades);
        $this->assertTrue($novedades->every(fn (Novedad $novedad): bool => $novedad->afecta_salario));
        $this->assertTrue($novedades->every(fn (Novedad $novedad): bool => $novedad->afecta_base_horas));

        // Cambiar el tipo después no modifica las novedades ya registradas.
        $tipo->update(['afecta_salario' => false, 'afecta_base_horas' => false]);

        $this->assertTrue($novedades->first()->fresh()->afecta_salario);
        $this->assertTrue($novedades->first()->fresh()->afecta_base_horas);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        return $user;
    }
}
