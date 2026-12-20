<?php

namespace Tests\Feature\Nomina;

use App\Models\AuditLog;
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
 * Edición y eliminación de empleados del catálogo de nómina.
 *
 * La edición conserva el historial de salarios (nueva vigencia) y el borrado
 * solo se permite cuando el empleado no tiene liquidaciones guardadas.
 */
class EmpleadoNominaEdicionTest extends TestCase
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

    private function admin(): User
    {
        $user = User::factory()->create(['area_key' => null]);
        $user->assignRole('super-admin');

        return $user;
    }

    private function usuarioDeArea(string $areaKey, array $permisos = ['nomina.view', 'nomina.parametros.edit']): User
    {
        $user = User::factory()->create(['area_key' => $areaKey]);

        foreach ($permisos as $permiso) {
            $user->givePermissionTo($permiso);
        }

        return $user;
    }

    private function empleadoDe(string $areaKey = 'comercial', string $cedula = '1001', int $salario = 1_750_905): Empleado
    {
        $empleado = Empleado::query()->create([
            'area_key' => $areaKey,
            'cedula' => $cedula,
            'nombre' => 'EMPLEADO DE PRUEBA',
            'activo' => true,
        ]);

        EmpleadoSalario::query()->create([
            'empleado_id' => $empleado->id,
            'salario' => $salario,
            'deducciones_fijas_quincena' => 0,
            'vigente_desde' => '2026-01-01',
            'vigente_hasta' => null,
        ]);

        return $empleado;
    }

    #[Test]
    public function edita_nombre_y_notas_sin_crear_nueva_vigencia_salarial(): void
    {
        $empleado = $this->empleadoDe();

        $this->actingAs($this->admin())
            ->put(route('nomina.empleados.update', $empleado), [
                'nombre' => 'Nombre corregido',
                'notas' => 'Nota nueva',
                'salario' => 1_750_905,
                'deducciones_fijas_quincena' => 0,
                'vigente_desde' => '2026-01-01',
            ])
            ->assertRedirect(route('nomina.empleados.index'));

        $empleado->refresh();

        // Los textos se persisten en mayúsculas y la cédula no cambia.
        $this->assertSame('NOMBRE CORREGIDO', $empleado->nombre);
        $this->assertSame('NOTA NUEVA', $empleado->notas);
        $this->assertSame('1001', $empleado->cedula);
        $this->assertSame(1, $empleado->salarios()->count());
        $this->assertSame(1_750_905, (int) $empleado->salarios()->first()->salario);
    }

    #[Test]
    public function cambiar_el_salario_con_fecha_posterior_cierra_la_vigencia_anterior(): void
    {
        $empleado = $this->empleadoDe();

        $this->actingAs($this->admin())
            ->put(route('nomina.empleados.update', $empleado), [
                'nombre' => 'EMPLEADO DE PRUEBA',
                'salario' => 2_000_000,
                'deducciones_fijas_quincena' => 50_000,
                'vigente_desde' => '2026-06-01',
            ])
            ->assertRedirect(route('nomina.empleados.index'));

        $salarios = $empleado->salarios()->orderBy('vigente_desde')->get();

        $this->assertCount(2, $salarios);
        $this->assertSame(1_750_905, (int) $salarios[0]->salario);
        $this->assertSame('2026-05-31', $salarios[0]->vigente_hasta->toDateString());
        $this->assertSame(2_000_000, (int) $salarios[1]->salario);
        $this->assertSame(50_000, (int) $salarios[1]->deducciones_fijas_quincena);
        $this->assertSame('2026-06-01', $salarios[1]->vigente_desde->toDateString());
        $this->assertNull($salarios[1]->vigente_hasta);
    }

    #[Test]
    public function corregir_el_salario_con_la_misma_fecha_no_duplica_vigencias(): void
    {
        $empleado = $this->empleadoDe();

        $this->actingAs($this->admin())
            ->put(route('nomina.empleados.update', $empleado), [
                'nombre' => 'EMPLEADO DE PRUEBA',
                'salario' => 1_800_000,
                'deducciones_fijas_quincena' => 0,
                'vigente_desde' => '2026-01-01',
            ])
            ->assertRedirect(route('nomina.empleados.index'));

        $salarios = $empleado->salarios()->get();

        $this->assertCount(1, $salarios);
        $this->assertSame(1_800_000, (int) $salarios[0]->salario);
    }

    #[Test]
    public function cambiar_solo_la_fecha_de_vigencia_actualiza_la_vigencia(): void
    {
        $empleado = $this->empleadoDe();

        // Mismos valores de salario: lo único que cambia es la fecha de inicio.
        $this->actingAs($this->admin())
            ->put(route('nomina.empleados.update', $empleado), [
                'nombre' => 'EMPLEADO DE PRUEBA',
                'salario' => 1_750_905,
                'deducciones_fijas_quincena' => 0,
                'vigente_desde' => '2026-02-01',
            ])
            ->assertRedirect(route('nomina.empleados.index'));

        $salarios = $empleado->salarios()->get();

        $this->assertCount(1, $salarios);
        $this->assertSame('2026-02-01', $salarios[0]->vigente_desde->toDateString());
        $this->assertSame(1_750_905, (int) $salarios[0]->salario);
    }

    #[Test]
    public function adelantar_la_fecha_de_vigencia_recorta_el_tramo_anterior(): void
    {
        $empleado = $this->empleadoDe();

        // Segundo tramo que arranca el 1 de junio.
        $this->actingAs($this->admin())
            ->put(route('nomina.empleados.update', $empleado), [
                'nombre' => 'EMPLEADO DE PRUEBA',
                'salario' => 2_000_000,
                'deducciones_fijas_quincena' => 0,
                'vigente_desde' => '2026-06-01',
            ])->assertRedirect();

        // Se corrige el tramo nuevo para que empiece antes: el anterior no debe solaparse.
        $this->actingAs($this->admin())
            ->put(route('nomina.empleados.update', $empleado), [
                'nombre' => 'EMPLEADO DE PRUEBA',
                'salario' => 2_000_000,
                'deducciones_fijas_quincena' => 0,
                'vigente_desde' => '2026-04-01',
            ])->assertRedirect();

        $salarios = $empleado->salarios()->orderBy('vigente_desde')->get();

        $this->assertCount(2, $salarios);
        $this->assertSame('2026-03-31', $salarios[0]->vigente_hasta->toDateString());
        $this->assertSame('2026-04-01', $salarios[1]->vigente_desde->toDateString());
    }

    #[Test]
    public function editar_solo_el_nombre_no_mueve_la_fecha_de_vigencia(): void
    {
        $empleado = $this->empleadoDe();

        $this->actingAs($this->admin())
            ->put(route('nomina.empleados.update', $empleado), [
                'nombre' => 'OTRO NOMBRE',
                'salario' => 1_750_905,
                'deducciones_fijas_quincena' => 0,
                'vigente_desde' => '2026-01-01',
            ])->assertRedirect();

        $this->assertSame('2026-01-01', $empleado->salarios()->first()->vigente_desde->toDateString());
    }

    #[Test]
    public function no_se_puede_editar_un_empleado_de_otra_area(): void
    {
        $ajeno = $this->empleadoDe('operaciones', '2002');

        $this->actingAs($this->usuarioDeArea('comercial'))
            ->put(route('nomina.empleados.update', $ajeno), [
                'nombre' => 'NOMBRE AJENO',
                'salario' => 1_750_905,
                'vigente_desde' => '2026-01-01',
            ])
            ->assertForbidden();

        $this->assertSame('EMPLEADO DE PRUEBA', $ajeno->fresh()->nombre);
    }

    #[Test]
    public function sin_permiso_de_parametros_no_se_puede_editar(): void
    {
        $empleado = $this->empleadoDe();

        $this->actingAs($this->usuarioDeArea('comercial', ['nomina.view']))
            ->put(route('nomina.empleados.update', $empleado), [
                'nombre' => 'NOMBRE NUEVO',
                'salario' => 1_750_905,
                'vigente_desde' => '2026-01-01',
            ])
            ->assertForbidden();
    }

    #[Test]
    public function elimina_un_empleado_sin_liquidaciones_con_sus_registros_dependientes(): void
    {
        $empleado = $this->empleadoDe();
        $tipo = TipoNovedad::query()->firstOrFail();

        Turno::query()->create([
            'empleado_id' => $empleado->id,
            'fecha' => '2026-01-05',
            'orden' => 1,
            'entrada' => '06:00',
            'salida' => '14:00',
        ]);

        Novedad::query()->create([
            'empleado_id' => $empleado->id,
            'tipo_novedad_id' => $tipo->id,
            'fecha' => '2026-01-06',
            'descuenta_auxilio' => true,
        ]);

        $this->actingAs($this->admin())
            ->delete(route('nomina.empleados.destroy', $empleado))
            ->assertRedirect(route('nomina.empleados.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('nomina_empleados', ['id' => $empleado->id]);
        $this->assertSame(0, Turno::query()->where('empleado_id', $empleado->id)->count());
        $this->assertSame(0, Novedad::query()->where('empleado_id', $empleado->id)->count());
        $this->assertSame(0, EmpleadoSalario::query()->where('empleado_id', $empleado->id)->count());
    }

    #[Test]
    public function no_elimina_un_empleado_con_liquidaciones_en_el_historico(): void
    {
        $empleado = $this->empleadoDe();

        Liquidacion::query()->create([
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'quincena' => 1,
            'tipo_uso' => 'validacion',
            'area_key' => 'comercial',
            'modo_calculo' => 'exacto',
            'salario_base' => 1_750_905,
            'salario_quincena' => 875_453,
            'dias_base' => 15,
            'neto' => 1_400_000,
        ]);

        $this->actingAs($this->admin())
            ->delete(route('nomina.empleados.destroy', $empleado))
            ->assertRedirect(route('nomina.empleados.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('nomina_empleados', ['id' => $empleado->id]);
        $this->assertSame(1, Liquidacion::query()->where('empleado_id', $empleado->id)->count());
    }

    #[Test]
    public function no_se_puede_eliminar_un_empleado_de_otra_area(): void
    {
        $ajeno = $this->empleadoDe('operaciones', '2002');

        $this->actingAs($this->usuarioDeArea('comercial'))
            ->delete(route('nomina.empleados.destroy', $ajeno))
            ->assertForbidden();

        $this->assertDatabaseHas('nomina_empleados', ['id' => $ajeno->id]);
    }

    #[Test]
    public function registra_en_auditoria_la_edicion_y_el_borrado(): void
    {
        $empleado = $this->empleadoDe();
        $user = $this->admin();

        $this->actingAs($user)->put(route('nomina.empleados.update', $empleado), [
            'nombre' => 'EMPLEADO EDITADO',
            'salario' => 1_750_905,
            'vigente_desde' => '2026-01-01',
        ])->assertRedirect();

        $this->actingAs($user)->delete(route('nomina.empleados.destroy', $empleado))
            ->assertRedirect();

        $this->assertSame(1, AuditLog::query()
            ->where('event_type', 'nomina_empleados')
            ->where('action', 'editar')
            ->count());

        $eliminar = AuditLog::query()
            ->where('event_type', 'nomina_empleados')
            ->where('action', 'eliminar')
            ->first();

        $this->assertNotNull($eliminar);
        $this->assertSame('1001', $eliminar->metadata['cedula'] ?? null);
    }

    #[Test]
    public function el_listado_muestra_editar_y_bloquea_el_borrado_con_historico(): void
    {
        $conHistorico = $this->empleadoDe('comercial', '1001');
        $sinHistorico = $this->empleadoDe('comercial', '2002');

        Liquidacion::query()->create([
            'empleado_id' => $conHistorico->id,
            'anio' => 2026,
            'mes' => 1,
            'quincena' => 1,
            'tipo_uso' => 'validacion',
            'area_key' => 'comercial',
            'modo_calculo' => 'exacto',
            'salario_base' => 1_750_905,
            'salario_quincena' => 875_453,
            'dias_base' => 15,
            'neto' => 1_400_000,
        ]);

        $respuesta = $this->actingAs($this->admin())
            ->get(route('nomina.empleados.index'));

        $respuesta->assertOk();
        $respuesta->assertSee('js-nomina-empleado-editar', false);
        $respuesta->assertSee('nomina-empleado-editar', false);

        // Solo el empleado sin histórico ofrece el formulario de borrado
        // (la acción se busca entrecomillada: sin eso coincide con /estado).
        $respuesta->assertSee('action="'.route('nomina.empleados.destroy', $sinHistorico).'"', false);
        $respuesta->assertDontSee('action="'.route('nomina.empleados.destroy', $conHistorico).'"', false);
    }
}
