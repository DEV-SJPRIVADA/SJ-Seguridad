<?php

namespace Tests\Feature\Nomina;

use App\Models\AuditLog;
use App\Models\Nomina\Empleado;
use App\Models\Nomina\Turno;
use App\Models\Nomina\TurnoProgramacion;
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
 * Programación mensual de turnos: grilla por empleado, modal por día y acciones
 * de vaciar día / agregar empleado.
 */
class TurnosGridTest extends TestCase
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
    public function la_grilla_muestra_cedula_nombre_dias_y_total_de_horas(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        TurnoProgramacion::query()->create([
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'orden' => 1,
        ]);

        Turno::query()->create([
            'empleado_id' => $empleado->id,
            'fecha' => '2026-01-05',
            'orden' => 1,
            'entrada' => '06:00',
            'salida' => '14:00',
        ]);

        $respuesta = $this->actingAs($this->admin())
            ->get(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        $respuesta->assertOk();
        $respuesta->assertSee('nomina-turnos-page__grid', false);
        // Encabezado del empleado y su total de horas del mes (8 h = 8,00).
        $respuesta->assertSee('1089000028-PRUEBA');
        $respuesta->assertSee('8,00');
        // Los 31 días de enero se renderizan como columnas.
        $respuesta->assertSee('nomina-turnos-page__dia-numero', false);
        // El modal captura horas con selectores de hora y minuto (24 h), no texto libre.
        $respuesta->assertSee('nomina-turno-modal__hora-par', false);
        $respuesta->assertSee('turno_entrada1_h');
        $respuesta->assertSee('turno_salida1_m');
        $respuesta->assertDontSee('type="time"', false);
        $this->assertCount(24, $respuesta->viewData('horasOpciones'));
        $this->assertCount(60, $respuesta->viewData('minutosOpciones'));
        $this->assertArrayHasKey('23', $respuesta->viewData('horasOpciones'));
        $this->assertArrayHasKey('59', $respuesta->viewData('minutosOpciones'));

        $grid = $respuesta->viewData('dias');
        $this->assertCount(31, $grid);
        $this->assertSame('2026-01-31', $grid[30]['fecha']);
    }

    #[Test]
    public function el_modo_eliminacion_permite_seleccionar_dias_con_clic_sostenido(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        TurnoProgramacion::query()->create([
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
            'orden' => 1,
        ]);

        Turno::query()->create([
            'empleado_id' => $empleado->id,
            'fecha' => '2026-01-05',
            'orden' => 1,
            'entrada' => '06:00',
            'salida' => '14:00',
        ]);

        $respuesta = $this->actingAs($this->admin())
            ->get(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        $respuesta->assertOk();
        // El arrastre arranca al presionar la celda (ratón o toque) y se
        // extiende con el movimiento del puntero sobre la grilla.
        $respuesta->assertSee('x-on:mousedown="iniciarArrastre(', false);
        $respuesta->assertSee('x-on:touchstart="iniciarToque(', false);
        $respuesta->assertSee('x-on:mousemove="moverRaton($event)"', false);
        $respuesta->assertSee('x-ref="gridWrap"', false);
        $respuesta->assertSee('mantenga presionado y arrastre', false);
    }

    #[Test]
    public function guarda_turnos_con_hora_militar_de_24_horas(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        $this->actingAs($this->admin())
            ->post(route('nomina.turnos.store'), [
                'empleado_id' => $empleado->id,
                'fecha' => '2026-01-05',
                'entrada1' => '18:30',
                'salida1' => '06:00',
                'entrada2' => '13:00',
                'salida2' => '16:45',
                'notas' => 'turno partido noche',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('nomina_turnos', [
            'empleado_id' => $empleado->id,
            'orden' => 1,
            'entrada' => '18:30',
            'salida' => '06:00',
            'notas' => 'TURNO PARTIDO NOCHE',
        ]);

        $this->assertDatabaseHas('nomina_turnos', [
            'empleado_id' => $empleado->id,
            'orden' => 2,
            'entrada' => '13:00',
            'salida' => '16:45',
        ]);
    }

    #[Test]
    public function rechaza_horas_que_no_estan_en_formato_militar(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        $this->actingAs($this->admin())
            ->post(route('nomina.turnos.store'), [
                'empleado_id' => $empleado->id,
                'fecha' => '2026-01-05',
                'entrada1' => '6:00 a. m.',
                'salida1' => '2:00 p. m.',
            ])
            ->assertSessionHasErrors('entrada1');

        $this->assertSame(0, Turno::query()->where('empleado_id', $empleado->id)->count());
    }

    #[Test]
    public function vaciar_dia_elimina_los_turnos_de_la_fecha(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        foreach ([1, 2] as $orden) {
            Turno::query()->create([
                'empleado_id' => $empleado->id,
                'fecha' => '2026-01-05',
                'orden' => $orden,
                'entrada' => $orden === 1 ? '06:00' : '18:00',
                'salida' => $orden === 1 ? '10:00' : '22:00',
            ]);
        }

        $this->actingAs($this->admin())
            ->post(route('nomina.turnos.dia.vaciar'), [
                'empleado_id' => $empleado->id,
                'fecha' => '2026-01-05',
            ])
            ->assertRedirect(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        $this->assertSame(0, Turno::query()->where('empleado_id', $empleado->id)->count());
    }

    #[Test]
    public function programar_agrega_empleados_existentes_al_mes_sin_crearlos(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();
        $totalAntes = Empleado::query()->count();

        $this->actingAs($this->admin())
            ->post(route('nomina.turnos.programar'), [
                'empleado_ids' => [$empleado->id],
                'anio' => 2026,
                'mes' => 1,
            ])
            ->assertRedirect(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        // No se crean empleados: solo se incorpora el existente al periodo.
        $this->assertSame($totalAntes, Empleado::query()->count());
        $this->assertDatabaseHas('nomina_turnos_programacion', [
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
        ]);

        // Repetir la acción no duplica la fila.
        $this->actingAs($this->admin())
            ->post(route('nomina.turnos.programar'), [
                'empleado_ids' => [$empleado->id],
                'anio' => 2026,
                'mes' => 1,
            ])
            ->assertRedirect();

        $this->assertSame(1, TurnoProgramacion::query()->count());
    }

    #[Test]
    public function la_grilla_solo_lista_empleados_programados(): void
    {
        $programado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        $otro = Empleado::query()->create([
            'cedula' => '77777777',
            'nombre' => 'OTRO EMPLEADO ACTIVO',
            'activo' => true,
        ]);

        TurnoProgramacion::query()->create([
            'empleado_id' => $programado->id,
            'anio' => 2026,
            'mes' => 1,
        ]);

        $respuesta = $this->actingAs($this->admin())
            ->get(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        $respuesta->assertOk();
        $respuesta->assertSee('1089000028-PRUEBA');

        // Solo el programado está en la grilla; el otro solo existe como disponible.
        $filas = $respuesta->viewData('filas');
        $this->assertSame([$programado->id], array_column($filas, 'id'));

        // El no programado queda disponible para agregarlo al mes.
        $disponibles = $respuesta->viewData('disponibles');
        $this->assertSame([$otro->id], array_column($disponibles, 'id'));
    }

    #[Test]
    public function quitar_saca_al_empleado_de_la_grilla_pero_conserva_sus_turnos(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        TurnoProgramacion::query()->create([
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
        ]);

        Turno::query()->create([
            'empleado_id' => $empleado->id,
            'fecha' => '2026-01-05',
            'orden' => 1,
            'entrada' => '06:00',
            'salida' => '14:00',
        ]);

        $this->actingAs($this->admin())
            ->post(route('nomina.turnos.quitar', $empleado), ['anio' => 2026, 'mes' => 1])
            ->assertRedirect(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        $this->assertSame(0, TurnoProgramacion::query()->count());
        // Los turnos del mes se conservan aunque la persona salga de la grilla.
        $this->assertSame(1, Turno::query()->where('empleado_id', $empleado->id)->count());

        $respuesta = $this->actingAs($this->admin())
            ->get(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        $respuesta->assertSee('Todavía no hay empleados programados', false);
    }

    #[Test]
    public function guardar_un_turno_programa_al_empleado_en_el_mes(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        $this->actingAs($this->admin())
            ->post(route('nomina.turnos.store'), [
                'empleado_id' => $empleado->id,
                'fecha' => '2026-01-05',
                'entrada1' => '06:00',
                'salida1' => '14:00',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('nomina_turnos_programacion', [
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
        ]);
    }

    #[Test]
    public function un_usuario_sin_permiso_de_validacion_no_puede_capturar_turnos(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();
        // El empleado y el usuario comparten área: el aislamiento por área
        // exige coincidencia para que la grilla lo muestre.
        $empleado->update(['area_key' => 'gestion_humana']);

        TurnoProgramacion::query()->create([
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
        ]);

        $soloConsulta = User::factory()->create(['area_key' => 'gestion_humana']);
        $soloConsulta->givePermissionTo('nomina.view');

        $this->actingAs($soloConsulta)
            ->get(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]))
            ->assertOk()
            ->assertSee('1089000028-PRUEBA')
            ->assertDontSee('x-on:dblclick', false);

        $this->actingAs($soloConsulta)
            ->post(route('nomina.turnos.store'), [
                'empleado_id' => $empleado->id,
                'fecha' => '2026-01-05',
                'entrada1' => '06:00',
                'salida1' => '14:00',
            ])
            ->assertForbidden();
    }

    #[Test]
    public function elimina_los_turnos_de_varios_dias_seleccionados(): void
    {
        $empleado = Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();

        $otro = Empleado::query()->create([
            'cedula' => '77777777',
            'nombre' => 'OTRO EMPLEADO ACTIVO',
            'activo' => true,
        ]);

        foreach ([
            ['fecha' => '2026-01-05', 'orden' => 1, 'entrada' => '06:00', 'salida' => '10:00'],
            ['fecha' => '2026-01-05', 'orden' => 2, 'entrada' => '18:00', 'salida' => '22:00'],
            ['fecha' => '2026-01-06', 'orden' => 1, 'entrada' => '06:00', 'salida' => '14:00'],
        ] as $turno) {
            Turno::query()->create([...$turno, 'empleado_id' => $empleado->id]);
        }

        // Turno de otro empleado en una fecha seleccionada: no se toca.
        Turno::query()->create([
            'empleado_id' => $otro->id,
            'fecha' => '2026-01-05',
            'orden' => 1,
            'entrada' => '06:00',
            'salida' => '14:00',
        ]);

        $this->actingAs($this->admin())
            ->post(route('nomina.turnos.eliminar'), [
                'dias' => [
                    "{$empleado->id}|2026-01-05",
                    "{$empleado->id}|2026-01-06",
                ],
                'anio' => 2026,
                'mes' => 1,
            ])
            ->assertRedirect(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        // Se borran todos los turnos de los días seleccionados del empleado.
        $this->assertSame(0, Turno::query()->where('empleado_id', $empleado->id)->count());
        $this->assertSame(1, Turno::query()->where('empleado_id', $otro->id)->count());

        $log = AuditLog::query()
            ->where('event_type', 'nomina_turnos')
            ->where('action', 'eliminar_seleccion')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame(2, $log->metadata['dias'] ?? null);
        $this->assertSame(3, $log->metadata['turnos'] ?? null);
    }

    #[Test]
    public function rechaza_una_seleccion_de_dias_con_formato_invalido(): void
    {
        $this->actingAs($this->admin())
            ->post(route('nomina.turnos.eliminar'), [
                'dias' => ['no-es-un-dia'],
                'anio' => 2026,
                'mes' => 1,
            ])
            ->assertSessionHasErrors('dias.0');
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        return $user;
    }
}
