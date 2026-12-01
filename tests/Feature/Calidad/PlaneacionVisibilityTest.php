<?php

namespace Tests\Feature\Calidad;

use App\Models\QualityPlanning\QualityPlanningDofa;
use App\Models\QualityPlanning\QualityPlanningDofaItem;
use App\Models\QualityPlanning\QualityPlanningIndicator;
use App\Models\QualityPlanning\QualityPlanningIndicatorVersion;
use App\Models\QualityPlanning\QualityPlanningObjective;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Alcance propio vs planeacion.view_all en indicadores y DOFA institucional.
 */
class PlaneacionVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $calidad;

    private User $director;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        PermissionCatalog::sync();

        $this->calidad = $this->userWith([
            'view.board.calidad.planeacion_estrategica',
            'planeacion.indicadores.edit',
            'planeacion.estrategia.edit',
            'planeacion.view_all',
        ]);
        $this->director = $this->userWith([
            'view.board.calidad.planeacion_estrategica',
            'planeacion.indicadores.edit',
            'planeacion.estrategia.edit',
        ]);
        $this->other = $this->userWith([
            'view.board.calidad.planeacion_estrategica',
            'planeacion.indicadores.edit',
            'planeacion.estrategia.edit',
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_director_lists_only_own_indicators(): void
    {
        $this->makeIndicator($this->director, 'IND-DIR');
        $this->makeIndicator($this->other, 'IND-OTH');

        $json = $this->actingAs($this->director)
            ->getJson(route('calidad.planeacion.indicadores.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 25,
            ]))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['recordsFiltered']);
        $this->assertStringContainsString('IND-DIR', $json['data'][0][0]);
        $this->assertStringNotContainsString('IND-OTH', json_encode($json['data']));
    }

    public function test_view_all_lists_every_indicator(): void
    {
        $this->makeIndicator($this->director, 'IND-DIR');
        $this->makeIndicator($this->other, 'IND-OTH');

        $json = $this->actingAs($this->calidad)
            ->getJson(route('calidad.planeacion.indicadores.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 25,
            ]))
            ->assertOk()
            ->json();

        $this->assertSame(2, $json['recordsFiltered']);
    }

    public function test_director_cannot_edit_someone_elses_indicator(): void
    {
        $indicator = $this->makeIndicator($this->other, 'IND-OTH');

        $this->actingAs($this->director)
            ->get(route('calidad.planeacion.indicadores.show', $indicator))
            ->assertForbidden();

        $this->actingAs($this->director)
            ->get(route('calidad.planeacion.indicadores.edit', $indicator))
            ->assertForbidden();

        $this->actingAs($this->calidad)
            ->get(route('calidad.planeacion.indicadores.edit', $indicator))
            ->assertOk();
    }

    public function test_director_cannot_create_dofa_header(): void
    {
        $this->actingAs($this->director)
            ->post(route('calidad.planeacion.estrategia.store'), $this->dofaPayload())
            ->assertForbidden();

        $this->actingAs($this->director)
            ->get(route('calidad.planeacion.estrategia'))
            ->assertOk()
            ->assertDontSee('aria-label="Nuevo DOFA"', false);
    }

    public function test_shared_dofa_keeps_one_record_and_scopes_contributions(): void
    {
        $this->actingAs($this->calidad)
            ->post(route('calidad.planeacion.estrategia.store'), $this->dofaPayload([
                'quadrants' => [],
            ]))
            ->assertRedirect();

        $dofa = QualityPlanningDofa::query()->firstOrFail();

        $this->actingAs($this->calidad)
            ->post(route('calidad.planeacion.estrategia.share', $dofa), [
                'assignees' => [
                    ['user_id' => $this->director->id],
                    ['user_id' => $this->other->id],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($this->director->fresh())
            ->post(route('calidad.planeacion.estrategia.items.store', $dofa), [
                'quadrant' => 'fortaleza',
                'description' => 'equipo del director',
            ])
            ->assertRedirect();

        $this->actingAs($this->other->fresh())
            ->post(route('calidad.planeacion.estrategia.items.store', $dofa), [
                'quadrant' => 'fortaleza',
                'description' => 'equipo del otro',
            ])
            ->assertRedirect();

        $this->assertSame(1, QualityPlanningDofa::query()->count());
        $this->assertSame(2, QualityPlanningDofaItem::query()->count());

        $this->actingAs($this->director->fresh())
            ->get(route('calidad.planeacion.estrategia.show', ['dofa' => $dofa, 'tab' => 'dofa']))
            ->assertOk()
            ->assertSee('EQUIPO DEL DIRECTOR')
            ->assertDontSee('EQUIPO DEL OTRO');

        $this->actingAs($this->calidad)
            ->get(route('calidad.planeacion.estrategia.show', ['dofa' => $dofa, 'tab' => 'dofa']))
            ->assertOk()
            ->assertSee('EQUIPO DEL DIRECTOR')
            ->assertSee('EQUIPO DEL OTRO');

        $this->actingAs($this->calidad)
            ->get(route('calidad.planeacion.estrategia.show', [
                'dofa' => $dofa,
                'tab' => 'dofa',
                'contributor' => $this->director->id,
            ]))
            ->assertOk()
            ->assertSee('EQUIPO DEL DIRECTOR')
            ->assertDontSee('EQUIPO DEL OTRO');
    }

    public function test_director_cannot_edit_header_or_delete_foreign_contribution(): void
    {
        $this->actingAs($this->calidad)
            ->post(route('calidad.planeacion.estrategia.store'), $this->dofaPayload(['quadrants' => []]))
            ->assertRedirect();

        $dofa = QualityPlanningDofa::query()->firstOrFail();

        $this->actingAs($this->calidad)
            ->post(route('calidad.planeacion.estrategia.share', $dofa), [
                'assignees' => [['user_id' => $this->director->id], ['user_id' => $this->other->id]],
            ])
            ->assertRedirect();

        $this->actingAs($this->other->fresh())
            ->post(route('calidad.planeacion.estrategia.items.store', $dofa), [
                'quadrant' => 'amenaza',
                'description' => 'riesgo ajeno',
            ])
            ->assertRedirect();

        $item = QualityPlanningDofaItem::query()->firstOrFail();

        $this->actingAs($this->director->fresh())
            ->patch(route('calidad.planeacion.estrategia.update', $dofa), $this->dofaPayload())
            ->assertForbidden();

        $this->actingAs($this->director->fresh())
            ->delete(route('calidad.planeacion.estrategia.items.destroy', $item))
            ->assertForbidden();

        $this->actingAs($this->calidad)
            ->delete(route('calidad.planeacion.estrategia.items.destroy', $item))
            ->assertRedirect();

        $this->assertSame(0, QualityPlanningDofaItem::query()->count());
    }

    public function test_objectives_follow_the_same_contributor_scope(): void
    {
        $this->actingAs($this->calidad)
            ->post(route('calidad.planeacion.estrategia.store'), $this->dofaPayload(['quadrants' => []]))
            ->assertRedirect();

        $dofa = QualityPlanningDofa::query()->firstOrFail();
        $this->actingAs($this->calidad)
            ->post(route('calidad.planeacion.estrategia.share', $dofa), [
                'assignees' => [['user_id' => $this->director->id], ['user_id' => $this->other->id]],
            ])
            ->assertRedirect();

        $this->actingAs($this->director->fresh())
            ->post(route('calidad.planeacion.estrategia.objectives.store', $dofa), [
                'title' => 'objetivo del director',
            ])
            ->assertRedirect();

        $this->actingAs($this->other->fresh())
            ->post(route('calidad.planeacion.estrategia.objectives.store', $dofa), [
                'title' => 'objetivo del otro',
            ])
            ->assertRedirect();

        $this->assertSame(2, QualityPlanningObjective::query()->count());

        $this->actingAs($this->director->fresh())
            ->get(route('calidad.planeacion.estrategia.show', ['dofa' => $dofa, 'tab' => 'objetivos']))
            ->assertOk()
            ->assertSee('OBJETIVO DEL DIRECTOR')
            ->assertDontSee('OBJETIVO DEL OTRO');
    }

    private function makeIndicator(User $owner, string $code): QualityPlanningIndicator
    {
        $indicator = QualityPlanningIndicator::factory()->create([
            'code' => $code,
            'created_by_user_id' => $owner->id,
        ]);
        QualityPlanningIndicatorVersion::factory()->create([
            'indicator_id' => $indicator->id,
        ]);

        return $indicator;
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function dofaPayload(array $override = []): array
    {
        return array_merge([
            'title' => 'DOFA institucional',
            'period_label' => '2026',
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31',
            'status' => QualityPlanningDofa::STATUS_DRAFT,
            'mission' => 'misión fija',
            'vision' => 'visión fija',
            'quadrants' => [],
        ], $override);
    }
}
