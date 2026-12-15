<?php

namespace Tests\Feature\Nomina;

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
 * Export a Excel del cálculo en vivo de la calculadora.
 */
class CalculadoraExportTest extends TestCase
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
    public function exporta_el_calculo_de_un_empleado(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial', ['nomina.view', 'nomina.validar', 'nomina.exportar']))
            ->get(route('nomina.calculadora.exportar', [
                'tipo_liquidacion' => 'empleado',
                'empleado_id' => $empleado->id,
                'anio' => 2026,
                'mes' => 1,
                'modo' => 'exacto',
            ]));

        $respuesta->assertOk();
        $respuesta->assertDownload('nomina_calculo_1001_2026-01.xlsx');
    }

    #[Test]
    public function el_export_no_guarda_en_el_historico(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');

        $this->actingAs($this->usuarioDeArea('comercial', ['nomina.view', 'nomina.validar', 'nomina.exportar']))
            ->get(route('nomina.calculadora.exportar', [
                'empleado_id' => $empleado->id,
                'anio' => 2026,
                'mes' => 1,
                'modo' => 'exacto',
            ]))
            ->assertOk();

        // Exportar es una consulta: el histórico queda intacto.
        $this->assertSame(0, Liquidacion::query()->count());
    }

    #[Test]
    public function el_export_exige_el_permiso_correspondiente(): void
    {
        $empleado = $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');

        $this->actingAs($this->usuarioDeArea('comercial'))
            ->get(route('nomina.calculadora.exportar', [
                'empleado_id' => $empleado->id,
                'anio' => 2026,
                'mes' => 1,
                'modo' => 'exacto',
            ]))
            ->assertForbidden();
    }

    #[Test]
    public function no_exporta_empleados_de_otra_area(): void
    {
        $ajeno = $this->empleadoDe('operaciones', '2002', 'EMPLEADO OPERACIONES');

        $this->actingAs($this->usuarioDeArea('comercial', ['nomina.view', 'nomina.validar', 'nomina.exportar']))
            ->get(route('nomina.calculadora.exportar', [
                'empleado_id' => $ajeno->id,
                'anio' => 2026,
                'mes' => 1,
                'modo' => 'exacto',
            ]))
            ->assertForbidden();
    }

    #[Test]
    public function la_calculadora_muestra_el_boton_de_exportar(): void
    {
        $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial', ['nomina.view', 'nomina.validar', 'nomina.exportar']))
            ->get(route('nomina.calculadora.index'));

        $respuesta->assertOk();
        $respuesta->assertSee('js-nomina-calculo-export', false);
        $respuesta->assertSee('Exportar a Excel');
    }

    #[Test]
    public function el_boton_de_exportar_se_oculta_sin_permiso(): void
    {
        $this->empleadoDe('comercial', '1001', 'EMPLEADO COMERCIAL');

        $respuesta = $this->actingAs($this->usuarioDeArea('comercial'))
            ->get(route('nomina.calculadora.index'));

        $respuesta->assertOk();
        $respuesta->assertDontSee('js-nomina-calculo-export', false);
    }

    /**
     * Usuario operativo del área con los permisos indicados.
     *
     * @param  list<string>  $permisos
     */
    private function usuarioDeArea(string $areaKey, array $permisos = ['nomina.view']): User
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
}
