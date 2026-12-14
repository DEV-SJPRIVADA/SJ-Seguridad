<?php

namespace Tests\Feature\Nomina;

use App\Models\Nomina\Empleado;
use App\Models\Nomina\EmpleadoSalario;
use App\Models\Nomina\Liquidacion;
use App\Models\Nomina\Novedad;
use App\Models\Nomina\TipoNovedad;
use App\Models\Nomina\Turno;
use App\Models\User;
use Database\Seeders\NominaFestivosSeeder;
use Database\Seeders\NominaParametrosSeeder;
use Database\Seeders\NominaTiposNovedadSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Aislamiento por área del simulador de nómina.
 *
 * Cada usuario opera solo los datos de su área; un administrador
 * (`manage.users`) no recibe filtro.
 */
class NominaAislamientoTest extends TestCase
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
        ]);
    }

    /**
     * Usuario operativo con permiso de nómina, asignado a un área concreta.
     */
    private function usuarioDeArea(string $areaKey, array $permisos = ['nomina.view', 'nomina.validar']): User
    {
        $user = User::factory()->create(['area_key' => $areaKey]);

        foreach ($permisos as $permiso) {
            $user->givePermissionTo($permiso);
        }

        return $user;
    }

    private function admin(): User
    {
        $user = User::factory()->create(['area_key' => null]);
        $user->assignRole('super-admin');

        return $user;
    }

    private function empleadoDe(string $areaKey, string $cedula, string $nombre = 'EMPLEADO'): Empleado
    {
        $empleado = Empleado::query()->create([
            'area_key' => $areaKey,
            'cedula' => $cedula,
            'nombre' => $nombre,
            'activo' => true,
        ]);

        EmpleadoSalario::query()->create([
            'empleado_id' => $empleado->id,
            'salario' => 1_750_905,
            'deducciones_fijas_quincena' => 0,
            'vigente_desde' => '2026-01-01',
            'vigente_hasta' => null,
        ]);

        return $empleado;
    }

    #[Test]
    public function la_calculadora_solo_ofrece_empleados_del_area_propia(): void
    {
        $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $this->empleadoDe('operaciones', '2002', 'EMPLEADO OPERACIONES');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->get(route('nomina.calculadora.index'));

        $respuesta->assertOk();
        $respuesta->assertSee('EMPLEADO COMERCIAL');
        $respuesta->assertDontSee('EMPLEADO OPERACIONES');
    }

    #[Test]
    public function no_se_puede_calcular_un_empleado_de_otra_area(): void
    {
        $ajeno = $this->empleadoDe('operaciones', '2002');

        $this->actingAs($this->usuarioDeArea('comercial'))
            ->post(route('nomina.calculadora.calcular'), [
                'tipo_liquidacion' => 'empleado',
                'empleado_id' => $ajeno->id,
                'anio' => 2026,
                'mes' => 1,
                'modo' => 'exacto',
                'guardar' => 0,
            ])
            ->assertForbidden();
    }

    #[Test]
    public function el_listado_de_empleados_oculta_otras_areas(): void
    {
        $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $this->empleadoDe('operaciones', '2002', 'EMPLEADO OPERACIONES');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial', ['nomina.view']))
            ->get(route('nomina.empleados.index'));

        $respuesta->assertOk();
        $respuesta->assertSee('EMPLEADO COMERCIAL');
        $respuesta->assertDontSee('EMPLEADO OPERACIONES');
    }

    #[Test]
    public function no_se_puede_inactivar_un_empleado_de_otra_area(): void
    {
        $ajeno = $this->empleadoDe('operaciones', '2002');

        $this->actingAs($this->usuarioDeArea('comercial', ['nomina.view', 'nomina.parametros.edit']))
            ->post(route('nomina.empleados.toggle', $ajeno))
            ->assertForbidden();

        $this->assertTrue($ajeno->fresh()->activo);
    }

    #[Test]
    public function las_novedades_solo_muestran_empleados_del_area_propia(): void
    {
        $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $this->empleadoDe('operaciones', '2002', 'EMPLEADO OPERACIONES');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->get(route('nomina.novedades.index'));

        $respuesta->assertOk();
        $respuesta->assertSee('EMPLEADO COMERCIAL');
        $respuesta->assertDontSee('EMPLEADO OPERACIONES');
    }

    #[Test]
    public function no_se_registran_novedades_sobre_empleados_de_otra_area(): void
    {
        $ajeno = $this->empleadoDe('operaciones', '2002');
        $tipo = TipoNovedad::query()->firstOrFail();

        $this->actingAs($this->usuarioDeArea('comercial'))
            ->post(route('nomina.novedades.store'), [
                'empleado_id' => $ajeno->id,
                'tipo_novedad_id' => $tipo->id,
                'fecha_desde' => '2026-01-05',
                'fecha_hasta' => '2026-01-05',
            ])
            ->assertForbidden();

        $this->assertSame(0, Novedad::query()->count());
    }

    #[Test]
    public function no_se_registran_turnos_sobre_empleados_de_otra_area(): void
    {
        $ajeno = $this->empleadoDe('operaciones', '2002');

        $this->actingAs($this->usuarioDeArea('comercial'))
            ->post(route('nomina.turnos.store'), [
                'empleado_id' => $ajeno->id,
                'fecha' => '2026-01-05',
                'entrada1' => '06:00',
                'salida1' => '14:00',
            ])
            ->assertForbidden();

        $this->assertSame(0, Turno::query()->count());
    }

    #[Test]
    public function el_empleado_registrado_hereda_el_area_de_quien_lo_crea(): void
    {
        $this->actingAs($this->usuarioDeArea('comercial', ['nomina.view', 'nomina.parametros.edit']))
            ->post(route('nomina.empleados.store'), [
                'cedula' => '1001',
                'nombre' => 'Nuevo empleado',
                'salario' => 1_750_905,
                'vigente_desde' => '2026-01-01',
            ])
            ->assertRedirect(route('nomina.empleados.index'));

        $this->assertDatabaseHas('nomina_empleados', [
            'cedula' => '1001',
            'area_key' => 'comercial',
        ]);
    }

    #[Test]
    public function un_usuario_sin_area_no_ve_registros(): void
    {
        $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');

        $user = User::factory()->create(['area_key' => null]);
        $user->givePermissionTo('nomina.view');

        $respuesta = $this->actingAs($user)->get(route('nomina.empleados.index'));

        $respuesta->assertOk();
        $respuesta->assertDontSee('EMPLEADO COMERCIAL');
    }

    #[Test]
    public function el_administrador_ve_todas_las_areas(): void
    {
        $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $this->empleadoDe('operaciones', '2002', 'EMPLEADO OPERACIONES');

        $respuesta = $this->actingAs($this->admin())
            ->get(route('nomina.empleados.index'));

        $respuesta->assertOk();
        $respuesta->assertSee('EMPLEADO COMERCIAL');
        $respuesta->assertSee('EMPLEADO OPERACIONES');
    }

    #[Test]
    public function no_se_sobrescribe_una_liquidacion_validada_por_otra_area(): void
    {
        // Un empleado que migró de área ya tiene su validación del periodo.
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');

        Liquidacion::query()->create([
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'quincena' => 1,
            'tipo_uso' => 'validacion',
            'area_key' => 'operaciones',
            'modo_calculo' => 'exacto',
            'salario_base' => 1_750_905,
            'salario_quincena' => 875_453,
            'dias_base' => 15,
            'neto' => 1_400_000,
        ]);

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->post(route('nomina.calculadora.calcular'), [
                'tipo_liquidacion' => 'empleado',
                'empleado_id' => $empleado->id,
                'anio' => 2026,
                'mes' => 1,
                'modo' => 'exacto',
                'guardar' => 1,
            ]);

        $respuesta->assertSessionHasErrors('calculo');

        // El mensaje debe ser el del conflicto, no otro fallo del motor.
        $error = session('errors')->first('calculo');
        $this->assertStringContainsString('ya fue validada por el área', (string) $error);

        // La validación original se conserva intacta.
        $this->assertSame(1_400_000, (int) Liquidacion::query()
            ->where('empleado_id', $empleado->id)
            ->where('quincena', 1)
            ->value('neto'));
    }

    #[Test]
    public function el_historico_se_renderiza_y_avisa_cuando_falta_el_area(): void
    {
        $conArea = $this->usuarioDeArea('comercial');
        $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');

        // Con área: la pantalla abre y lista solo lo propio.
        $this->actingAs($conArea)
            ->get(route('nomina.liquidaciones.index'))
            ->assertOk()
            ->assertDontSee('no tiene un área asignada');

        // Sin área: aviso explícito en la pantalla.
        $sinArea = User::factory()->create(['area_key' => null]);
        $sinArea->givePermissionTo('nomina.view');

        $this->actingAs($sinArea)
            ->get(route('nomina.liquidaciones.index'))
            ->assertOk()
            ->assertSee('no tiene un área asignada')
            ->assertDontSee('EMPLEADO COMERCIAL');
    }

    #[Test]
    public function el_historico_solo_muestra_liquidaciones_del_area_propia(): void
    {
        $propio = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $ajeno = $this->empleadoDe('operaciones', '2002', 'EMPLEADO OPERACIONES');

        foreach ([[$propio, 'comercial'], [$ajeno, 'operaciones']] as [$empleado, $area]) {
            Liquidacion::query()->create([
                'empleado_id' => $empleado->id,
                'anio' => 2026,
                'mes' => 1,
                'quincena' => 1,
                'tipo_uso' => 'validacion',
                'area_key' => $area,
                'modo_calculo' => 'exacto',
                'salario_base' => 1_750_905,
                'salario_quincena' => 875_453,
                'dias_base' => 15,
                'neto' => 1_500_000,
            ]);
        }

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->getJson(route('nomina.liquidaciones.datatable', ['draw' => 1]));

        $respuesta->assertOk();
        $respuesta->assertJsonPath('recordsTotal', 1);
        $respuesta->assertJsonPath('data.0.cedula', '1001');
    }
}
