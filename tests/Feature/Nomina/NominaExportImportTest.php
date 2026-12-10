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
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class NominaExportImportTest extends TestCase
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

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        return $user;
    }

    #[Test]
    public function descarga_la_plantilla_de_turnos(): void
    {
        $respuesta = $this->actingAs($this->superAdmin())->get(route('nomina.turnos.plantilla'));

        $respuesta->assertOk();
        $respuesta->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }

    #[Test]
    public function importa_turnos_desde_csv(): void
    {
        $csv = "FECHA,CEDULA,ENTRADA1,SALIDA1,ENTRADA2,SALIDA2\n"
            ."01/01/2026,1089000028-PRUEBA,18:00,06:00,,\n"
            ."02/01/2026,1089000028-PRUEBA,06:00,14:00,,\n";

        $respuesta = $this->actingAs($this->superAdmin())->post(route('nomina.turnos.importar'), [
            'archivo' => UploadedFile::fake()->createWithContent('turnos.csv', $csv),
        ]);

        $respuesta->assertRedirect();
        $respuesta->assertSessionHas('success');

        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        $this->assertSame(2, Turno::query()->where('empleado_id', $empleado->id)->count());
        $this->assertDatabaseHas('nomina_turnos', [
            'empleado_id' => $empleado->id,
            'fecha' => '2026-01-01 00:00:00',
            'entrada' => '18:00',
            'salida' => '06:00',
        ]);
    }

    #[Test]
    public function reporta_cedulas_no_registradas_sin_crear_turnos(): void
    {
        $csv = "FECHA,CEDULA,ENTRADA1,SALIDA1\n"
            ."01/01/2026,9999999999,06:00,14:00\n";

        $respuesta = $this->actingAs($this->superAdmin())->post(route('nomina.turnos.importar'), [
            'archivo' => UploadedFile::fake()->createWithContent('turnos.csv', $csv),
        ]);

        $respuesta->assertRedirect();
        $respuesta->assertSessionHas('import_failures');

        $this->assertSame(0, Turno::query()->count());
    }

    #[Test]
    public function el_datatable_de_liquidaciones_responde_json(): void
    {
        $user = $this->superAdmin();
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        Liquidacion::query()->create([
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'quincena' => 1,
            'tipo_uso' => 'validacion',
            'modo_calculo' => 'exacto',
            'salario_base' => 1_750_905,
            'salario_quincena' => 875_453,
            'dias_base' => 15,
            'neto' => 1_500_000,
        ]);

        $respuesta = $this->actingAs($user)->getJson(route('nomina.liquidaciones.datatable', [
            'anio' => 2026,
            'draw' => 1,
        ]));

        $respuesta->assertOk();
        $respuesta->assertJsonPath('recordsTotal', 1);
        $respuesta->assertJsonPath('data.0.periodo', '2026-01');
        $respuesta->assertJsonPath('data.0.neto', 1_500_000);
    }

    #[Test]
    public function exportar_exige_el_permiso_correspondiente(): void
    {
        $sinPermiso = User::factory()->create();
        $sinPermiso->givePermissionTo('nomina.view');

        $this->actingAs($sinPermiso)
            ->get(route('nomina.liquidaciones.export'))
            ->assertForbidden();

        $this->actingAs($this->superAdmin())
            ->get(route('nomina.liquidaciones.export'))
            ->assertOk();
    }
}
