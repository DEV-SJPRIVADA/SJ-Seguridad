<?php

namespace Tests\Feature\Nomina;

use App\Models\Nomina\Empleado;
use App\Models\Nomina\SerieTurno;
use App\Models\Nomina\SerieTurnoDia;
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
 * Series reutilizables de turnos: CRUD, previsualización y aplicación sobre
 * la grilla mensual (alcance mes o año).
 */
class SeriesTurnosTest extends TestCase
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
    public function crea_una_serie_con_dias_de_turno_y_descanso(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('nomina.series.store'), [
                'nombre' => ' Ciclo 4x4 ',
                'descripcion' => 'Rotación de prueba',
                'dias' => [
                    [
                        'descanso' => false,
                        'entrada1' => '06:00',
                        'salida1' => '14:00',
                        'entrada2' => '',
                        'salida2' => '',
                        'notas' => 'turno diurno',
                    ],
                    ['descanso' => true],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('serie.nombre', 'CICLO 4X4')
            ->assertJsonCount(2, 'serie.dias');

        $this->assertDatabaseHas('nomina_series_turnos', [
            'nombre' => 'CICLO 4X4',
            'descripcion' => 'ROTACIÓN DE PRUEBA',
        ]);

        $serie = SerieTurno::query()->where('nombre', 'CICLO 4X4')->firstOrFail();

        $this->assertDatabaseHas('nomina_series_turnos_dias', [
            'serie_id' => $serie->id,
            'orden' => 1,
            'descanso' => false,
            'entrada1' => '06:00',
            'salida1' => '14:00',
        ]);

        $this->assertDatabaseHas('nomina_series_turnos_dias', [
            'serie_id' => $serie->id,
            'orden' => 2,
            'descanso' => true,
        ]);
    }

    #[Test]
    public function rechaza_una_serie_con_turnos_superpuestos(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('nomina.series.store'), [
                'nombre' => 'CICLO SUPERPUESTO',
                'dias' => [
                    [
                        'descanso' => false,
                        'entrada1' => '06:00',
                        'salida1' => '14:00',
                        'entrada2' => '13:00',
                        'salida2' => '15:00',
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('dias.0.entrada1');

        $this->assertSame(0, SerieTurno::query()->count());
    }

    #[Test]
    public function un_usuario_sin_permiso_de_parametros_no_puede_crear_series(): void
    {
        $validador = User::factory()->create();
        $validador->givePermissionTo('nomina.validar');

        $this->actingAs($validador)
            ->postJson(route('nomina.series.store'), [
                'nombre' => 'CICLO NO AUTORIZADO',
                'dias' => [
                    [
                        'descanso' => false,
                        'entrada1' => '06:00',
                        'salida1' => '14:00',
                    ],
                ],
            ])
            ->assertForbidden();

        $this->assertSame(0, SerieTurno::query()->count());
    }

    #[Test]
    public function previsualiza_la_aplicacion_al_final_del_mes_sin_escribir_turnos(): void
    {
        $empleado = $this->empleado();
        $serie = $this->serieDosDias();

        $this->actingAs($this->admin())
            ->postJson(route('nomina.series.preview', $serie), [
                'empleado_id' => $empleado->id,
                'fecha' => '2026-01-30',
                'alcance' => 'mes',
            ])
            ->assertOk()
            ->assertJsonPath('resumen.dias_totales', 2)
            ->assertJsonPath('resumen.dias_con_turnos', 1)
            ->assertJsonPath('resumen.dias_descanso', 1)
            ->assertJsonPath('resumen.turnos', 1)
            ->assertJsonPath('resumen.desde', '2026-01-30')
            ->assertJsonPath('resumen.hasta', '2026-01-31');

        $this->assertSame(0, Turno::query()->count());
    }

    #[Test]
    public function aplica_la_serie_al_mes_y_reemplaza_los_turnos_del_rango(): void
    {
        $empleado = $this->empleado();
        $serie = $this->serieDosDias();

        Turno::query()->create([
            'empleado_id' => $empleado->id,
            'fecha' => '2026-01-30',
            'orden' => 1,
            'entrada' => '22:00',
            'salida' => '06:00',
        ]);

        $this->actingAs($this->admin())
            ->post(route('nomina.series.aplicar', $serie), [
                'empleado_id' => $empleado->id,
                'fecha' => '2026-01-30',
                'alcance' => 'mes',
            ])
            ->assertRedirect(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]));

        // El día 1 del ciclo reemplaza el turno previo del 30.
        $this->assertDatabaseHas('nomina_turnos', [
            'empleado_id' => $empleado->id,
            'fecha' => '2026-01-30',
            'entrada' => '06:00',
            'salida' => '14:00',
        ]);

        // El día 2 del ciclo es descanso: queda sin turnos.
        $this->assertSame(0, Turno::query()
            ->where('empleado_id', $empleado->id)
            ->whereDate('fecha', '2026-01-31')
            ->count());

        // Aplicar un turno dentro de un rango implica programar el mes.
        $this->assertDatabaseHas('nomina_turnos_programacion', [
            'empleado_id' => $empleado->id,
            'anio' => 2026,
            'mes' => 1,
        ]);
    }

    #[Test]
    public function aplica_la_serie_al_anio_y_programa_todos_los_meses_alcanzados(): void
    {
        $empleado = $this->empleado();
        $serie = $this->serieDosDias();

        $this->actingAs($this->admin())
            ->post(route('nomina.series.aplicar', $serie), [
                'empleado_id' => $empleado->id,
                'fecha' => '2026-10-31',
                'alcance' => 'anio',
            ])
            ->assertRedirect(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 10]));

        foreach ([10, 11, 12] as $mes) {
            $this->assertDatabaseHas('nomina_turnos_programacion', [
                'empleado_id' => $empleado->id,
                'anio' => 2026,
                'mes' => $mes,
            ]);
        }

        $this->assertGreaterThan(0, Turno::query()
            ->where('empleado_id', $empleado->id)
            ->whereDate('fecha', '2026-12-30')
            ->count());
    }

    #[Test]
    public function eliminar_la_serie_conserva_los_turnos_ya_aplicados(): void
    {
        $empleado = $this->empleado();
        $serie = $this->serieDosDias();

        Turno::query()->create([
            'empleado_id' => $empleado->id,
            'fecha' => '2026-01-30',
            'orden' => 1,
            'entrada' => '06:00',
            'salida' => '14:00',
        ]);

        $this->actingAs($this->admin())
            ->deleteJson(route('nomina.series.destroy', $serie))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseMissing('nomina_series_turnos', ['id' => $serie->id]);
        $this->assertDatabaseMissing('nomina_series_turnos_dias', ['serie_id' => $serie->id]);
        $this->assertSame(1, Turno::query()->where('empleado_id', $empleado->id)->count());
    }

    #[Test]
    public function actualiza_una_serie_y_reemplaza_sus_dias(): void
    {
        $serie = $this->serieDosDias();

        $this->actingAs($this->admin())
            ->putJson(route('nomina.series.update', $serie), [
                'nombre' => 'ciclo actualizado',
                'descripcion' => 'nueva descripción',
                'dias' => [
                    [
                        'descanso' => false,
                        'entrada1' => '22:00',
                        'salida1' => '06:00',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('serie.nombre', 'CICLO ACTUALIZADO')
            ->assertJsonCount(1, 'serie.dias');

        $serie->refresh();

        $this->assertSame('CICLO ACTUALIZADO', $serie->nombre);
        $this->assertSame(1, $serie->dias()->count());
        $this->assertDatabaseHas('nomina_series_turnos_dias', [
            'serie_id' => $serie->id,
            'orden' => 1,
            'entrada1' => '22:00',
            'salida1' => '06:00',
        ]);
    }

    #[Test]
    public function un_usuario_solo_consulta_no_ve_el_modulo_de_series(): void
    {
        $consulta = User::factory()->create();
        $consulta->givePermissionTo('nomina.view');

        $this->actingAs($consulta)
            ->get(route('nomina.turnos.index', ['anio' => 2026, 'mes' => 1]))
            ->assertOk()
            ->assertDontSee('nomina-series', false)
            ->assertDontSee('Series de turnos');
    }

    private function empleado(): Empleado
    {
        return Empleado::query()->where('cedula', '1089000028-PRUEBA')->firstOrFail();
    }

    /**
     * Ciclo de dos días: un turno diurno y un descanso.
     */
    private function serieDosDias(): SerieTurno
    {
        $serie = SerieTurno::query()->create([
            'nombre' => 'CICLO DOS DÍAS',
            'descripcion' => 'Turno y descanso alternados',
        ]);

        SerieTurnoDia::query()->create([
            'serie_id' => $serie->id,
            'orden' => 1,
            'descanso' => false,
            'entrada1' => '06:00',
            'salida1' => '14:00',
        ]);

        SerieTurnoDia::query()->create([
            'serie_id' => $serie->id,
            'orden' => 2,
            'descanso' => true,
        ]);

        return $serie;
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('super-admin');

        return $user;
    }
}
