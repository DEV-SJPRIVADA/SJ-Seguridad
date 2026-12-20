<?php

namespace Tests\Feature\Nomina;

use App\Models\AuditLog;
use App\Models\Nomina\Parametro;
use App\Models\User;
use Database\Seeders\NominaParametrosSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Las vigencias de parámetros se pueden corregir y eliminar desde Parámetros.
 *
 * Editar sirve para arreglar una fila mal digitada; eliminar sirve para borrar
 * una vigencia creada por error. En ambos casos queda auditoría y el histórico
 * de liquidaciones conserva su propio snapshot de parámetros.
 */
class ParametrosVigenciaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleAndPermissionSeeder::class,
            NominaParametrosSeeder::class,
        ]);
    }

    #[Test]
    public function actualiza_los_valores_de_una_vigencia(): void
    {
        $parametro = Parametro::query()->firstOrFail();

        // Editar corrige la fila elegida; no debe crear una vigencia nueva.
        $vigenciasAntes = Parametro::query()->count();

        $this->actingAs($this->admin())
            ->put(route('nomina.parametros.update', $parametro), $this->payload([
                'vigente_desde' => '2026-01-01',
                'smmlv' => 1_800_000,
                'auxilio_transporte' => 260_000,
                'notas' => 'Ajuste de prueba',
            ]))
            ->assertRedirect(route('nomina.parametros.index'))
            ->assertSessionHasNoErrors();

        $parametro->refresh();

        $this->assertSame(1_800_000, $parametro->smmlv);
        $this->assertSame(260_000, $parametro->auxilio_transporte);
        // Las notas son texto libre: se persisten en mayúsculas.
        $this->assertSame('AJUSTE DE PRUEBA', $parametro->notas);
        $this->assertSame($vigenciasAntes, Parametro::query()->count());

        $log = AuditLog::query()
            ->where('event_type', 'nomina_parametros')
            ->where('action', 'actualizar')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($parametro->id, $log->metadata['parametro_id'] ?? null);
        $this->assertSame(1_750_905, (int) ($log->metadata['antes']['smmlv'] ?? 0));
        $this->assertSame(1_800_000, (int) ($log->metadata['despues']['smmlv'] ?? 0));
    }

    #[Test]
    public function la_vigencia_editada_conserva_su_propia_fecha(): void
    {
        $parametro = Parametro::query()->firstOrFail();

        // La unicidad de `vigente_desde` ignora la fila que se está editando.
        $this->actingAs($this->admin())
            ->put(route('nomina.parametros.update', $parametro), $this->payload([
                'vigente_desde' => '2026-01-01',
                'smmlv' => 1_760_000,
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame(1_760_000, $parametro->fresh()->smmlv);
    }

    #[Test]
    public function rechaza_mover_una_vigencia_a_una_fecha_ya_registrada(): void
    {
        $parametro = Parametro::query()->firstOrFail();

        Parametro::query()->create($this->payload([
            'vigente_desde' => '2026-07-01',
            'vigente_hasta' => null,
        ]));

        $this->actingAs($this->admin())
            ->put(route('nomina.parametros.update', $parametro), $this->payload([
                'vigente_desde' => '2026-07-01',
            ]))
            ->assertSessionHasErrors('vigente_desde');
    }

    #[Test]
    public function elimina_una_vigencia_registrada_por_error(): void
    {
        $parametro = Parametro::query()->create($this->payload([
            'vigente_desde' => '2027-01-01',
            'vigente_hasta' => null,
        ]));

        $this->actingAs($this->admin())
            ->delete(route('nomina.parametros.destroy', $parametro))
            ->assertRedirect(route('nomina.parametros.index'));

        $this->assertDatabaseMissing('nomina_parametros', ['id' => $parametro->id]);

        $log = AuditLog::query()
            ->where('event_type', 'nomina_parametros')
            ->where('action', 'eliminar')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame('2027-01-01', $log->metadata['vigente_desde'] ?? null);
    }

    #[Test]
    public function un_usuario_sin_permiso_de_parametros_no_puede_editar_ni_eliminar(): void
    {
        $parametro = Parametro::query()->firstOrFail();

        $consulta = User::factory()->create();
        $consulta->givePermissionTo('nomina.view');

        $this->actingAs($consulta)
            ->put(route('nomina.parametros.update', $parametro), $this->payload(['smmlv' => 9_999_999]))
            ->assertForbidden();

        $this->actingAs($consulta)
            ->delete(route('nomina.parametros.destroy', $parametro))
            ->assertForbidden();

        $this->assertSame(1_750_905, $parametro->fresh()->smmlv);
    }

    #[Test]
    public function la_tabla_de_vigencias_muestra_las_acciones_solo_con_permiso(): void
    {
        $parametro = Parametro::query()->firstOrFail();

        $admin = $this->actingAs($this->admin())->get(route('nomina.parametros.index'));

        $admin->assertOk();
        $admin->assertSee(route('nomina.parametros.destroy', $parametro), false);
        $admin->assertSee('Editar vigencia');

        $consulta = User::factory()->create();
        $consulta->givePermissionTo('nomina.view');

        $this->actingAs($consulta)
            ->get(route('nomina.parametros.index'))
            ->assertOk()
            ->assertDontSee('Editar vigencia');
    }

    /**
     * Payload completo de una vigencia, con los valores legales por defecto.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'vigente_desde' => '2026-01-01',
            'vigente_hasta' => null,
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
            'smmlv' => 1_750_905,
            'auxilio_transporte' => 249_095,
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
            'tvf_constitutivo_salario' => '1',
        ], $overrides);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        return $user;
    }
}
