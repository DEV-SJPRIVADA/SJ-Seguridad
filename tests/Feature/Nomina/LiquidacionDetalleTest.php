<?php

namespace Tests\Feature\Nomina;

use App\Models\AuditLog;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\EmpleadoSalario;
use App\Models\Nomina\Liquidacion;
use App\Models\User;
use Database\Seeders\NominaFestivosSeeder;
use Database\Seeders\NominaParametrosSeeder;
use Database\Seeders\NominaTiposNovedadSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Detalle de una liquidación guardada y export de una sola quincena.
 */
class LiquidacionDetalleTest extends TestCase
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
    public function el_datatable_expone_el_boton_de_detalle(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $liquidacion = $this->liquidacion($empleado, 'comercial');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->getJson(route('nomina.liquidaciones.datatable', ['anio' => 2026]));

        $respuesta->assertOk();
        $respuesta->assertJsonPath('recordsTotal', 1);

        $acciones = (string) $respuesta->json('data.0.acciones');
        $this->assertStringContainsString('js-nomina-liquidacion-detalle', $acciones);
        // La URL viaja relativa para no depender de APP_URL en el navegador.
        $this->assertStringContainsString(
            route('nomina.liquidaciones.show', $liquidacion, absolute: false),
            $acciones,
        );
    }

    #[Test]
    public function el_datatable_expone_el_boton_de_eliminar_con_permiso_de_captura(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $liquidacion = $this->liquidacion($empleado, 'comercial');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->getJson(route('nomina.liquidaciones.datatable', ['anio' => 2026]));

        $acciones = (string) $respuesta->json('data.0.acciones');
        $this->assertStringContainsString('js-confirm-delete', $acciones);
        $this->assertStringContainsString(
            route('nomina.liquidaciones.destroy', $liquidacion, absolute: false),
            $acciones,
        );
    }

    #[Test]
    public function el_datatable_no_expone_el_boton_de_eliminar_sin_permiso_de_captura(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $this->liquidacion($empleado, 'comercial');

        // Solo consulta: ve el detalle, no puede borrar del histórico.
        $respuesta = $this->actingAs($this->usuarioDeArea('comercial', ['nomina.view']))
            ->getJson(route('nomina.liquidaciones.datatable', ['anio' => 2026]));

        $acciones = (string) $respuesta->json('data.0.acciones');
        $this->assertStringContainsString('js-nomina-liquidacion-detalle', $acciones);
        $this->assertStringNotContainsString('js-confirm-delete', $acciones);
    }

    #[Test]
    public function eliminar_una_liquidacion_la_borra_del_historico_y_la_audita(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $liquidacion = $this->liquidacion($empleado, 'comercial');
        $user = $this->usuarioDeArea('comercial');

        $this->actingAs($user)
            ->delete(route('nomina.liquidaciones.destroy', $liquidacion))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('nomina_liquidaciones', ['id' => $liquidacion->id]);

        $log = AuditLog::query()
            ->where('module', 'nomina')
            ->where('event_type', 'nomina_liquidaciones')
            ->where('action', 'eliminar')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($liquidacion->id, $log->metadata['liquidacion_id'] ?? null);
        $this->assertSame('1001', $log->metadata['cedula'] ?? null);
        $this->assertSame(2026, $log->metadata['anio'] ?? null);
        $this->assertSame(1, $log->metadata['quincena'] ?? null);
        $this->assertSame('comercial', $log->metadata['area_key'] ?? null);
    }

    #[Test]
    public function eliminar_exige_el_permiso_de_captura(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $liquidacion = $this->liquidacion($empleado, 'comercial');

        $this->actingAs($this->usuarioDeArea('comercial', ['nomina.view']))
            ->delete(route('nomina.liquidaciones.destroy', $liquidacion))
            ->assertForbidden();

        $this->assertDatabaseHas('nomina_liquidaciones', ['id' => $liquidacion->id]);
    }

    #[Test]
    public function no_se_puede_eliminar_una_liquidacion_de_otra_area(): void
    {
        $ajeno = $this->empleadoDe('operaciones', '2002', 'EMPLEADO OPERACIONES');
        $liquidacion = $this->liquidacion($ajeno, 'operaciones');

        $this->actingAs($this->usuarioDeArea('comercial'))
            ->delete(route('nomina.liquidaciones.destroy', $liquidacion))
            ->assertNotFound();

        $this->assertDatabaseHas('nomina_liquidaciones', ['id' => $liquidacion->id]);
    }

    #[Test]
    public function se_puede_eliminar_una_liquidacion_de_tipo_oficial(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $liquidacion = $this->liquidacion($empleado, 'comercial');
        $liquidacion->update(['tipo_uso' => Liquidacion::TIPO_USO_OFICIAL]);

        $this->actingAs($this->usuarioDeArea('comercial'))
            ->delete(route('nomina.liquidaciones.destroy', $liquidacion))
            ->assertRedirect();

        $this->assertDatabaseMissing('nomina_liquidaciones', ['id' => $liquidacion->id]);
    }

    #[Test]
    public function el_detalle_devuelve_el_desglose_guardado(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $liquidacion = $this->liquidacion($empleado, 'comercial');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->getJson(route('nomina.liquidaciones.show', $liquidacion));

        $respuesta->assertOk();
        $respuesta->assertJsonPath('id', $liquidacion->id);
        $respuesta->assertJsonPath('empleado', 'EMPLEADO COMERCIAL');
        $respuesta->assertJsonPath('quincena_label', 'Q1');
        $respuesta->assertJsonPath('sin_detalle', false);
        $respuesta->assertJsonPath('puede_exportar', false);

        // El cuerpo llega renderizado con la tarjeta de quincena de la calculadora.
        $html = (string) $respuesta->json('html');
        $this->assertStringContainsString('Devengos', $html);
        $this->assertStringContainsString('Deducciones y bases', $html);
        $this->assertStringContainsString('Ver detalle por día', $html);
        $this->assertStringContainsString('15/01/26', $html);
        // Advertencias guardadas del cálculo.
        $this->assertStringContainsString('Advertencias del cálculo', $html);
    }

    #[Test]
    public function un_registro_sin_detalle_json_muestra_solo_los_totales(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');

        $liquidacion = Liquidacion::query()->create([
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
            't_dev' => 900_000,
            'neto' => 850_000,
            'detalle_json' => null,
        ]);

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->getJson(route('nomina.liquidaciones.show', $liquidacion));

        $respuesta->assertOk();
        $respuesta->assertJsonPath('sin_detalle', true);
        // Sin desglose por día, pero los totales de la fila siguen visibles.
        $this->assertStringContainsString('900.000', (string) $respuesta->json('html'));
    }

    #[Test]
    public function el_detalle_de_otra_area_responde_404(): void
    {
        $ajeno = $this->empleadoDe('operaciones', '2002', 'EMPLEADO OPERACIONES');
        $liquidacion = $this->liquidacion($ajeno, 'operaciones');

        $this->actingAs($this->usuarioDeArea('comercial'))
            ->getJson(route('nomina.liquidaciones.show', $liquidacion))
            ->assertNotFound();
    }

    #[Test]
    public function el_detalle_exige_permiso_de_acceso_al_modulo(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $liquidacion = $this->liquidacion($empleado, 'comercial');

        $sinPermiso = User::factory()->create(['area_key' => 'comercial']);

        $this->actingAs($sinPermiso)
            ->getJson(route('nomina.liquidaciones.show', $liquidacion))
            ->assertForbidden();
    }

    #[Test]
    public function exportar_una_quincena_descarga_el_archivo(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $liquidacion = $this->liquidacion($empleado, 'comercial');

        $user = $this->usuarioDeArea('comercial', ['nomina.view', 'nomina.exportar']);

        $respuesta = $this->actingAs($user)
            ->get(route('nomina.liquidaciones.export-one', $liquidacion));

        $respuesta->assertOk();
        $respuesta->assertDownload('nomina_liquidacion_1001_2026-01_Q1.xlsx');
    }

    #[Test]
    public function exportar_una_quincena_exige_el_permiso_de_exportacion(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');
        $liquidacion = $this->liquidacion($empleado, 'comercial');

        $this->actingAs($this->usuarioDeArea('comercial'))
            ->get(route('nomina.liquidaciones.export-one', $liquidacion))
            ->assertForbidden();
    }

    #[Test]
    public function el_modal_de_detalle_se_renderiza_en_el_historico(): void
    {
        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->get(route('nomina.liquidaciones.index'));

        $respuesta->assertOk();
        $respuesta->assertSee('nomina-liquidacion-detalle', false);
        $respuesta->assertSee('nomina-liquidacion-open', false);
        $respuesta->assertSee('Exportar a Excel');
    }

    /**
     * Usuario operativo del área con los permisos indicados.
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

    private function liquidacion(Empleado $empleado, string $areaKey): Liquidacion
    {
        return Liquidacion::query()->create([
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'quincena' => 1,
            'tipo_uso' => 'validacion',
            'area_key' => $areaKey,
            'modo_calculo' => 'exacto',
            'salario_base' => 1_750_905,
            'salario_quincena' => 875_453,
            'dias_base' => 15,
            't_dev' => 900_000,
            'neto' => 850_000,
            'detalle_json' => $this->detalleJson($empleado),
        ]);
    }

    /**
     * Detalle con la misma forma que guarda `LiquidacionResultado::toArray()`.
     *
     * @return array<string, mixed>
     */
    private function detalleJson(Empleado $empleado): array
    {
        return [
            'anio' => 2026,
            'mes' => 1,
            'quincena' => 1,
            'quincena_label' => 'Quincena 1',
            'modo' => 'exacto',
            'area_key' => $empleado->area_key,
            'empleado' => [
                'id' => $empleado->id,
                'cedula' => $empleado->cedula,
                'nombre' => $empleado->nombre,
                'salario' => 1_750_905,
                'deducciones_fijas_quincena' => 0,
            ],
            'dias' => [[
                'fecha' => '2026-01-15',
                'es_domingo' => false,
                'es_festivo' => false,
                'es_descanso' => false,
                'tiene_novedad' => false,
                'novedades' => [],
                'turnos' => ['06:00-14:00'],
                'minutos_trabajados' => 480,
                'horas_trabajadas' => '8:00',
                'horas_basicas' => '8:00',
                'horas_total_liquidado' => '8:00',
                'categorias' => [
                    'rn' => ['unidades' => 0, 'horas' => '0:00'],
                    'rfd' => ['unidades' => 0, 'horas' => '0:00'],
                    'rfn' => ['unidades' => 0, 'horas' => '0:00'],
                    'hed' => ['unidades' => 0, 'horas' => '0:00'],
                    'hen' => ['unidades' => 0, 'horas' => '0:00'],
                    'hefd' => ['unidades' => 0, 'horas' => '0:00'],
                    'hefn' => ['unidades' => 0, 'horas' => '0:00'],
                ],
                'segmentos' => [],
            ]],
            'sumatoria' => [
                'horas_total' => '8:00',
                'horas_basicas' => '8:00',
                'horas_recargos' => '0:00',
                'horas_extras' => '0:00',
            ],
            'valores' => [
                'salario_base' => 1_750_905,
                'salario_quincena' => 875_453,
                'valor_hora' => '7295.44',
                'total_recargos' => 0,
                'total_extras' => 0,
                't_dev' => 900_000,
                'auxilio' => 24_547,
                'tvf' => 0,
                'dias_novedad' => 0,
                'dias_novedad_salario' => 0,
                'ibc' => 900_000,
                'salud' => 36_000,
                'pension' => 36_000,
                'otras_deducciones' => 0,
                'neto' => 850_000,
                'exactos' => [],
            ],
            'advertencias' => ['El salario no estaba vigente 1 día (2026-01-01): no se paga salario base en ese día.'],
        ];
    }
}
