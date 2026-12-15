<?php

namespace Tests\Feature\Nomina;

use App\Models\Nomina\Empleado;
use App\Models\Nomina\EmpleadoSalario;
use App\Models\Nomina\Novedad;
use App\Models\Nomina\TipoNovedad;
use App\Models\Nomina\TurnoProgramacion;
use App\Models\User;
use Database\Seeders\NominaFestivosSeeder;
use Database\Seeders\NominaParametrosSeeder;
use Database\Seeders\NominaTiposNovedadSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Novedades: listado de solo consulta con DataTable server-side y captura
 * trasladada a Turnos (por día en el modal y por rango en la barra).
 */
class NovedadesListadoTest extends TestCase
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

    #[Test]
    public function el_listado_es_de_consulta_y_no_incluye_el_formulario_de_alta(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->get(route('nomina.novedades.index', [
                'desde' => '2026-01-01',
                'hasta' => '2026-01-31',
            ]));

        $respuesta->assertOk();
        // Tabla server-side cableada y sin formulario de registro por rango.
        $respuesta->assertSee('js-nomina-novedades-datatable', false);
        // El endpoint se arma con los filtros del periodo (el & va escapado en HTML).
        $respuesta->assertSee('nomina/novedades/datatable', false);
        $respuesta->assertSee('desde=2026-01-01', false);
        $respuesta->assertSee('hasta=2026-01-31', false);
        $respuesta->assertDontSee('Registrar novedad por rango');
        // Sin formulario de alta: no hay fecha_desde ni botón de registro en la vista.
        $respuesta->assertDontSee('name="fecha_desde"', false);
        // El filtro de empleado se alimenta del área del usuario.
        $respuesta->assertSee($empleado->nombre);
    }

    #[Test]
    public function el_datatable_filtra_por_rango_de_fechas_y_area(): void
    {
        $propio = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $ajeno = $this->empleadoDe('operaciones', '2002', 'EMPLEADO OPERACIONES');
        $tipo = TipoNovedad::query()->firstOrFail();

        $this->novedad($propio, $tipo, '2026-01-10');
        $this->novedad($propio, $tipo, '2026-03-10');
        $this->novedad($ajeno, $tipo, '2026-01-11');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->getJson(route('nomina.novedades.datatable', [
                'desde' => '2026-01-01',
                'hasta' => '2026-01-31',
                'draw' => 3,
            ]));

        $respuesta->assertOk();
        $respuesta->assertJsonPath('draw', 3);
        $respuesta->assertJsonPath('recordsFiltered', 1);
        $respuesta->assertJsonPath('data.0.empleado', 'EMPLEADO COMERCIAL');
        $respuesta->assertJsonPath('data.0.fecha', '10/01/26');
    }

    #[Test]
    public function el_datatable_busca_por_cedula_o_tipo(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $tipo = TipoNovedad::query()->firstOrFail();

        $this->novedad($empleado, $tipo, '2026-01-10');

        $porCedula = $this->actingAs($this->usuarioDeArea('comercial'))
            ->getJson(route('nomina.novedades.datatable', [
                'desde' => '2026-01-01',
                'hasta' => '2026-01-31',
                'search' => ['value' => '1001'],
            ]));

        $porCedula->assertOk();
        $porCedula->assertJsonPath('recordsFiltered', 1);

        $sinCoincidencia = $this->actingAs($this->usuarioDeArea('comercial'))
            ->getJson(route('nomina.novedades.datatable', [
                'desde' => '2026-01-01',
                'hasta' => '2026-01-31',
                'search' => ['value' => 'NO-EXISTE-999'],
            ]));

        $sinCoincidencia->assertOk();
        $sinCoincidencia->assertJsonPath('recordsFiltered', 0);
    }

    #[Test]
    public function registrar_una_novedad_devuelve_a_turnos_del_periodo(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $tipo = TipoNovedad::query()->where('codigo', 'AUSENCIA')->firstOrFail();

        $this->actingAs($this->usuarioDeArea('comercial'))
            ->post(route('nomina.novedades.store'), [
                'empleado_id' => $empleado->id,
                'tipo_novedad_id' => $tipo->id,
                'fecha_desde' => '2026-01-05',
                'fecha_hasta' => '2026-01-06',
                'notas' => 'ausencia justificada',
            ])
            ->assertRedirect(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        // El rango se expande a una fila por día y las notas van en mayúsculas.
        $this->assertSame(2, Novedad::query()->where('empleado_id', $empleado->id)->count());
        $this->assertSame(
            'AUSENCIA JUSTIFICADA',
            (string) Novedad::query()->whereDate('fecha', '2026-01-05')->value('notas'),
        );
    }

    #[Test]
    public function la_grilla_de_turnos_expone_las_novedades_del_mes(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $tipo = TipoNovedad::query()->firstOrFail();

        TurnoProgramacion::query()->create([
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'orden' => 1,
        ]);

        $this->novedad($empleado, $tipo, '2026-01-07');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->get(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        $respuesta->assertOk();
        // El chip de la celda y la sección de novedad del modal están cableados.
        $respuesta->assertSee('nomina-turnos-page__novedad', false);
        $respuesta->assertSee('Novedad del día');
        $respuesta->assertSee('nomina-turno-novedad', false);
        $respuesta->assertSee('Registrar novedad por rango');

        // El payload de Alpine lleva la novedad indexada por empleado y fecha.
        $payload = $respuesta->viewData('payload');
        $this->assertArrayHasKey((string) $empleado->id, $payload['novedades']);
        $this->assertArrayHasKey('2026-01-07', $payload['novedades'][(string) $empleado->id]);
        $this->assertSame(1, $respuesta->viewData('resumen')['novedades']);
        $this->assertNotEmpty($payload['tiposNovedad']);
    }

    #[Test]
    public function el_modal_de_rango_no_bloquea_fechas_posteriores(): void
    {
        $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->get(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        $respuesta->assertOk();

        // Los campos de fecha son libres: sin `max`/`min` cruzados que impidan
        // escribir una fecha posterior (el rango se normaliza en JS).
        $respuesta->assertSee('id="novedad_rango_desde"', false);
        $respuesta->assertSee('id="novedad_rango_hasta"', false);
        $respuesta->assertDontSee('x-bind:max="novedadRango.hasta"', false);
        $respuesta->assertDontSee('x-bind:min="novedadRango.desde"', false);
        $respuesta->assertSee('normalizarRangoNovedad()', false);
    }

    #[Test]
    public function admite_un_rango_de_novedad_en_meses_posteriores(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $tipo = TipoNovedad::query()->firstOrFail();

        // El formulario no restringe al mes visible de la grilla.
        $this->actingAs($this->usuarioDeArea('comercial'))
            ->post(route('nomina.novedades.store'), [
                'empleado_id' => $empleado->id,
                'tipo_novedad_id' => $tipo->id,
                'fecha_desde' => '2026-08-10',
                'fecha_hasta' => '2026-08-11',
            ])
            ->assertRedirect(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 8]));

        $this->assertSame(2, Novedad::query()->where('empleado_id', $empleado->id)->count());
    }

    #[Test]
    public function un_usuario_sin_permiso_de_validacion_no_elimina_novedades(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $tipo = TipoNovedad::query()->firstOrFail();
        $novedad = $this->novedad($empleado, $tipo, '2026-01-10');

        $this->actingAs($this->usuarioDeArea('comercial', ['nomina.view']))
            ->delete(route('nomina.novedades.destroy', $novedad))
            ->assertForbidden();

        $this->assertNotNull($novedad->fresh());
    }

    /**
     * Usuario operativo con permisos de nómina dentro de un área.
     *
     * @param  list<string>  $permisos
     */
    private function usuarioDeArea(string $areaKey, array $permisos = ['nomina.view', 'nomina.validar']): User
    {
        $user = User::factory()->create(['area_key' => $areaKey]);

        foreach ($permisos as $permiso) {
            $user->givePermissionTo($permiso);
        }

        return $user;
    }

    private function empleadoDe(string $areaKey, string $cedula, string $nombre): Empleado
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

    private function novedad(Empleado $empleado, TipoNovedad $tipo, string $fecha): Novedad
    {
        return Novedad::query()->create([
            'empleado_id' => $empleado->id,
            'fecha' => $fecha,
            'tipo_novedad_id' => $tipo->id,
            'descuenta_auxilio' => (bool) $tipo->descuenta_auxilio,
            'afecta_salario' => (bool) $tipo->afecta_salario,
            'afecta_base_horas' => (bool) $tipo->afecta_base_horas,
        ]);
    }
}
