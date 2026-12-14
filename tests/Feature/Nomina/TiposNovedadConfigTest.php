<?php

namespace Tests\Feature\Nomina;

use App\Models\AuditLog;
use App\Models\Nomina\TipoNovedad;
use App\Models\User;
use Database\Seeders\NominaParametrosSeeder;
use Database\Seeders\NominaTiposNovedadSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Los tipos de novedad son configurables: sus banderas definen el efecto en el
 * cálculo y quedan auditadas al crear o editar el tipo.
 */
class TiposNovedadConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RoleAndPermissionSeeder::class,
            NominaParametrosSeeder::class,
            NominaTiposNovedadSeeder::class,
        ]);
    }

    #[Test]
    public function actualiza_las_banderas_de_un_tipo_de_novedad(): void
    {
        $tipo = TipoNovedad::query()->where('codigo', 'INCAPACIDAD')->firstOrFail();

        $this->actingAs($this->admin())
            ->put(route('nomina.parametros.tipos.update', $tipo), [
                'codigo' => 'incapacidad',
                'nombre' => 'Incapacidad laboral',
                'descuenta_auxilio' => '1',
                'afecta_salario' => '1',
                'afecta_base_horas' => '1',
                'activo' => '1',
                'orden' => 15,
            ])
            ->assertRedirect(route('nomina.parametros.index'));

        $tipo->refresh();

        // El código y el nombre se guardan en mayúsculas.
        $this->assertSame('INCAPACIDAD', $tipo->codigo);
        $this->assertSame('INCAPACIDAD LABORAL', $tipo->nombre);
        $this->assertTrue($tipo->descuenta_auxilio);
        $this->assertTrue($tipo->afecta_salario);
        $this->assertTrue($tipo->afecta_base_horas);
        $this->assertTrue($tipo->activo);
        $this->assertSame(15, $tipo->orden);

        $log = AuditLog::query()
            ->where('event_type', 'nomina_parametros')
            ->where('action', 'tipo_actualizar')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($tipo->id, $log->metadata['tipo_novedad_id'] ?? null);
        $this->assertFalse($log->metadata['antes']['afecta_salario'] ?? true);
        $this->assertTrue($log->metadata['despues']['afecta_salario'] ?? false);
    }

    #[Test]
    public function crea_un_tipo_de_novedad_con_sus_banderas(): void
    {
        $this->actingAs($this->admin())
            ->post(route('nomina.parametros.tipos.store'), [
                'codigo' => 'permiso_especial',
                'nombre' => 'Permiso especial',
                'descuenta_auxilio' => '1',
                'afecta_salario' => '1',
                'afecta_base_horas' => '1',
                'activo' => '1',
                'orden' => 90,
            ])
            ->assertRedirect(route('nomina.parametros.index'));

        $tipo = TipoNovedad::query()->where('codigo', 'PERMISO_ESPECIAL')->firstOrFail();

        $this->assertSame('PERMISO ESPECIAL', $tipo->nombre);
        $this->assertTrue($tipo->descuenta_auxilio);
        $this->assertTrue($tipo->afecta_salario);
        $this->assertTrue($tipo->afecta_base_horas);
        $this->assertTrue($tipo->activo);

        $this->assertSame(1, AuditLog::query()
            ->where('event_type', 'nomina_parametros')
            ->where('action', 'tipo_crear')
            ->count());
    }

    #[Test]
    public function rechaza_un_codigo_de_tipo_repetido(): void
    {
        $this->actingAs($this->admin())
            ->post(route('nomina.parametros.tipos.store'), [
                'codigo' => 'incapacidad',
                'nombre' => 'Otra incapacidad',
                'activo' => '1',
            ])
            ->assertSessionHasErrors('codigo');

        $this->assertSame(8, TipoNovedad::query()->count());
    }

    #[Test]
    public function un_validador_no_puede_editar_los_tipos_de_novedad(): void
    {
        $tipo = TipoNovedad::query()->where('codigo', 'INCAPACIDAD')->firstOrFail();

        $validador = User::factory()->create();
        $validador->givePermissionTo('nomina.validar');

        $this->actingAs($validador)
            ->put(route('nomina.parametros.tipos.update', $tipo), [
                'codigo' => 'INCAPACIDAD',
                'nombre' => 'INCAPACIDAD LABORAL',
                'afecta_salario' => '1',
                'activo' => '1',
            ])
            ->assertForbidden();

        $this->assertFalse($tipo->fresh()->afecta_salario);
    }

    #[Test]
    public function la_pagina_de_parametros_muestra_los_tipos_editables(): void
    {
        $tipo = TipoNovedad::query()->where('codigo', 'INCAPACIDAD')->firstOrFail();

        $respuesta = $this->actingAs($this->admin())->get(route('nomina.parametros.index'));

        $respuesta->assertOk();
        $respuesta->assertSee('Afecta base de horas');
        $respuesta->assertSee('form="tipo-novedad-'.$tipo->id.'"', false);
        $respuesta->assertSee(route('nomina.parametros.tipos.update', $tipo), false);

        // Un usuario de solo consulta ve la tabla en modo lectura.
        $consulta = User::factory()->create();
        $consulta->givePermissionTo('nomina.view');

        $this->actingAs($consulta)
            ->get(route('nomina.parametros.index'))
            ->assertOk()
            ->assertDontSee('form="tipo-novedad-', false);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        return $user;
    }
}
