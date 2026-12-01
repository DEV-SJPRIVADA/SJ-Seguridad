<?php

namespace Tests\Feature\Calidad;

use App\Models\QualityPlanning\QualityPlanningIndicator;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PlaneacionDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->editor = User::factory()->create(['must_change_password' => false]);
        $this->editor->givePermissionTo([
            'view.board.calidad.planeacion_estrategica',
            'planeacion.indicadores.edit',
            'planeacion.dashboard.view',
        ]);
    }

    public function test_owner_sees_only_own_published_indicators(): void
    {
        $this->travelTo(Carbon::parse('2026-04-10 09:00:00'));
        $this->publishedIndicator('IND-OWN');

        $other = User::factory()->create(['must_change_password' => false]);
        $other->givePermissionTo([
            'view.board.calidad.planeacion_estrategica',
            'planeacion.indicadores.edit',
            'planeacion.dashboard.view',
        ]);
        $this->actingAs($other)
            ->post(route('calidad.planeacion.indicadores.store'), $this->indicatorPayload(['code' => 'IND-OTH']))
            ->assertRedirect();
        $otherIndicator = QualityPlanningIndicator::query()->where('code', 'IND-OTH')->firstOrFail();
        $this->actingAs($other)
            ->post(route('calidad.planeacion.indicadores.publish', $otherIndicator))
            ->assertRedirect();

        // El layout muestra session('status') con el código del último publish.
        $this->flushSession();

        $this->actingAs($this->editor)
            ->get(route('calidad.planeacion.dashboard', ['year' => 2026, 'month' => 4]))
            ->assertOk()
            ->assertSee('IND-OWN')
            ->assertDontSee('IND-OTH');
    }

    public function test_view_all_sees_every_published_indicator(): void
    {
        $this->travelTo(Carbon::parse('2026-04-10 09:00:00'));
        $this->publishedIndicator('IND-OWN');

        $other = User::factory()->create(['must_change_password' => false]);
        $other->givePermissionTo([
            'view.board.calidad.planeacion_estrategica',
            'planeacion.indicadores.edit',
            'planeacion.dashboard.view',
        ]);
        $this->actingAs($other)
            ->post(route('calidad.planeacion.indicadores.store'), $this->indicatorPayload(['code' => 'IND-OTH']))
            ->assertRedirect();
        $otherIndicator = QualityPlanningIndicator::query()->where('code', 'IND-OTH')->firstOrFail();
        $this->actingAs($other)
            ->post(route('calidad.planeacion.indicadores.publish', $otherIndicator))
            ->assertRedirect();

        $calidad = User::factory()->create(['must_change_password' => false]);
        $calidad->givePermissionTo([
            'view.board.calidad.planeacion_estrategica',
            'planeacion.indicadores.edit',
            'planeacion.dashboard.view',
            'planeacion.view_all',
        ]);

        $this->actingAs($calidad)
            ->get(route('calidad.planeacion.dashboard', ['year' => 2026, 'month' => 4]))
            ->assertOk()
            ->assertSee('IND-OWN')
            ->assertSee('IND-OTH')
            ->assertSee('Indicadores')
            ->assertSee('En verde');
    }

    public function test_dashboard_is_forbidden_without_view_permission(): void
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo([
            'view.board.calidad.planeacion_estrategica',
            'planeacion.indicadores.edit',
        ]);

        $this->actingAs($user)
            ->get(route('calidad.planeacion.dashboard'))
            ->assertForbidden();
    }

    private function publishedIndicator(string $code): QualityPlanningIndicator
    {
        $this->actingAs($this->editor)
            ->post(route('calidad.planeacion.indicadores.store'), $this->indicatorPayload([
                'code' => $code,
            ]))
            ->assertRedirect();

        $indicator = QualityPlanningIndicator::query()->where('code', $code)->firstOrFail();

        $this->actingAs($this->editor)
            ->post(route('calidad.planeacion.indicadores.publish', $indicator))
            ->assertRedirect();

        return $indicator->fresh(['versions', 'currentPublishedVersion', 'assignees']);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function indicatorPayload(array $override = []): array
    {
        return array_merge([
            'code' => 'IND-001',
            'name' => 'eficacia del proceso',
            'objective' => 'medir el cumplimiento',
            'process_key' => 'gestion_gerencial',
            'unit' => 'percentage',
            'frequency' => 'monthly',
            'target_value' => 90,
            'target_operator' => '>=',
            'critical_value' => 70,
            'formula' => '((campo_1 / campo_2) + campo_3) * 100',
            'fields' => [
                ['key' => 'campo_1', 'label' => 'numerador', 'decimals' => 2, 'required' => '1'],
                ['key' => 'campo_2', 'label' => 'denominador', 'decimals' => 2, 'required' => '1'],
                ['key' => 'campo_3', 'label' => 'factor', 'decimals' => 2, 'required' => '1'],
            ],
        ], $override);
    }
}
