<?php

namespace Tests\Feature\Nomina;

use App\Models\AuditLog;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\TipoNovedad;
use App\Models\Nomina\Turno;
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
 * La auditoría del módulo debe registrar cada mutación de datos, no solo el cálculo.
 */
class NominaAuditoriaTest extends TestCase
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
    public function registra_la_creacion_de_un_empleado(): void
    {
        $this->actingAs($this->admin())
            ->post(route('nomina.empleados.store'), [
                'cedula' => '1234567890',
                'nombre' => 'Empleado de prueba',
                'salario' => 2_500_000,
                'deducciones_fijas_quincena' => 150_000,
                'vigente_desde' => '2026-01-01',
            ])
            ->assertRedirect(route('nomina.empleados.index'));

        $log = AuditLog::query()
            ->where('module', 'nomina')
            ->where('event_type', 'nomina_empleados')
            ->where('action', 'crear')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('1234567890', $log->metadata['cedula'] ?? null);
    }

    #[Test]
    public function registra_turnos_y_novedades(): void
    {
        $user = $this->admin();
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();
        $tipo = TipoNovedad::query()->activo()->orderBy('orden')->firstOrFail();

        $this->actingAs($user)->post(route('nomina.turnos.store'), [
            'empleado_id' => $empleado->id,
            'fecha' => '2026-01-05',
            'entrada1' => '18:00',
            'salida1' => '06:00',
        ])->assertRedirect();

        $this->actingAs($user)->post(route('nomina.novedades.store'), [
            'empleado_id' => $empleado->id,
            'tipo_novedad_id' => $tipo->id,
            'fecha_desde' => '2026-01-06',
            'fecha_hasta' => '2026-01-07',
        ])->assertRedirect();

        $turno = Turno::query()->where('empleado_id', $empleado->id)->firstOrFail();

        $this->actingAs($user)
            ->delete(route('nomina.turnos.destroy', $turno))
            ->assertRedirect();

        $this->assertSame(1, AuditLog::query()
            ->where('event_type', 'nomina_turnos')
            ->where('action', 'guardar')
            ->count());

        $this->assertSame(1, AuditLog::query()
            ->where('event_type', 'nomina_turnos')
            ->where('action', 'eliminar')
            ->count());

        $log = AuditLog::query()
            ->where('event_type', 'nomina_novedades')
            ->where('action', 'crear')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame(2, $log->metadata['dias'] ?? null);
    }

    #[Test]
    public function registra_la_nueva_vigencia_de_parametros_y_festivos(): void
    {
        $user = $this->admin();

        $this->actingAs($user)->post(route('nomina.parametros.store'), [
            'vigente_desde' => '2027-01-01',
            'dias_base_quincena' => 15,
            'horas_base_semana_1' => 44,
            'horas_base_semana_2' => 44,
            'horas_base_semana_3' => 44,
            'horas_base_semana_4' => 44,
            'horas_base_dia_suelto' => 8,
            'divisor_horas' => 220,
            'divisor_dias' => 30,
            'nocturno_inicio' => 19,
            'nocturno_fin' => 6,
            'smmlv' => 1_900_000,
            'auxilio_transporte' => 260_000,
            'pct_rn' => 35,
            'pct_rfd' => 80,
            'pct_rfn' => 115,
            'pct_hed' => 125,
            'pct_hen' => 175,
            'pct_hefd' => 205,
            'pct_hefn' => 255,
            'pct_salud' => 4,
            'pct_pension' => 4,
            'ibc_piso_smmlv' => 1,
            'ibc_tope_smmlv' => 25,
        ])->assertRedirect(route('nomina.parametros.index'));

        $this->actingAs($user)->post(route('nomina.parametros.festivos.store'), [
            'fecha' => '2027-01-20',
            'nombre' => 'Festivo de prueba',
        ])->assertRedirect(route('nomina.parametros.index'));

        // Fecha repetida: debe fallar la validación, no la base de datos.
        $this->actingAs($user)->post(route('nomina.parametros.festivos.store'), [
            'fecha' => '2027-01-01',
            'nombre' => 'Año nuevo repetido',
        ])->assertSessionHasErrors('fecha');

        $this->assertSame(1, AuditLog::query()
            ->where('event_type', 'nomina_parametros')
            ->where('action', 'crear')
            ->count());

        $this->assertSame(1, AuditLog::query()
            ->where('event_type', 'nomina_parametros')
            ->where('action', 'festivo_crear')
            ->count());
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        return $user;
    }
}
