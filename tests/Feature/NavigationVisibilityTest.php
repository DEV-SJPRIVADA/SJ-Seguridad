<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Navigation\NavigationResolver;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class NavigationVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_super_admin_sees_audit_tab_in_administracion_module(): void
    {
        $user = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->firstOrFail();

        $this->assertTrue($user->can('system.view.audit'));

        $nav = app(NavigationResolver::class)->resolve($user, 'admin.audit.index');

        $adminModule = collect($nav['appNavigation'])->firstWhere('key', 'administracion');

        $this->assertNotNull($adminModule);

        $tabLabels = collect($adminModule['items'] ?? [])->pluck('label')->all();

        $this->assertContains('Auditoría del sistema', $tabLabels);
    }

    public function test_super_admin_sees_canonical_requisitions_board_once(): void
    {
        $user = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->firstOrFail();

        $nav = app(NavigationResolver::class)->resolve($user, 'dashboard');

        $this->assertSame(1, $this->countBoardInNavigation($nav, 'requisiciones'));

        $areaKeys = collect($nav['appNavigation'])->pluck('key')->values()->all();

        $this->assertContains('gestion_humana', $areaKeys);
        $this->assertContains('compras', $areaKeys);
        $this->assertNotContains('programacion', $areaKeys);
        $this->assertNotContains('juridico', $areaKeys);
    }

    public function test_director_sees_only_compras_area_for_purchase_approval(): void
    {
        // area_key explícito: UserFactory lo asigna aleatorio y el director no
        // pertenece a un área (el rol ya trae la bandeja de compras y TIC).
        $director = User::factory()->create([
            'area_key' => null,
            'must_change_password' => false,
        ]);
        $director->assignRole('director');

        $nav = app(NavigationResolver::class)->resolve($director, 'dashboard');

        $areaKeys = collect($nav['appNavigation'])->pluck('key')->values()->all();

        $this->assertSame(['compras', 'tic'], $areaKeys);
        $this->assertNotContains('gestion_humana', $areaKeys);
        $this->assertNotContains('calidad', $areaKeys);

        $comprasBoards = collect(collect($nav['appNavigation'])->firstWhere('key', 'compras')['items'] ?? [])
            ->pluck('label')
            ->all();
        $this->assertContains(config('access.boards.solicitudes_compra'), $comprasBoards);
        $this->assertNotContains(config('access.boards.dashboard'), $comprasBoards);
    }

    public function test_administrador_sees_gestion_humana_requisitions_for_management_approval(): void
    {
        $admin = User::factory()->create(['must_change_password' => false]);
        $admin->assignRole('administrador');

        $nav = app(NavigationResolver::class)->resolve($admin, 'dashboard');

        $areaKeys = collect($nav['appNavigation'])->pluck('key')->values()->all();

        $this->assertContains('gestion_humana', $areaKeys);
        $this->assertContains('compras', $areaKeys);

        $ghBoards = collect(collect($nav['appNavigation'])->firstWhere('key', 'gestion_humana')['items'] ?? [])
            ->pluck('label')
            ->all();
        $this->assertContains(config('access.boards.requisiciones'), $ghBoards);
    }

    public function test_operaciones_requester_sees_only_operaciones_area(): void
    {
        $user = User::factory()->create([
            'area_key' => 'operaciones',
            'must_change_password' => false,
        ]);
        $user->givePermissionTo([
            'requisitions.tab.solicitar',
            'requisitions.tab.seguimiento',
        ]);

        $nav = app(NavigationResolver::class)->resolve($user, 'dashboard');

        $areaKeys = collect($nav['appNavigation'])->pluck('key')->values()->all();

        $this->assertSame(['operaciones'], $areaKeys);
        $this->assertSame(1, $this->countBoardInNavigation($nav, 'requisiciones'));
    }

    public function test_compras_processing_user_sees_compras_boards(): void
    {
        $user = User::factory()->create([
            'area_key' => 'compras',
            'must_change_password' => false,
        ]);
        $user->givePermissionTo([
            'purchase.tab.processing',
            'view.board.compras.suministros',
            'view.board.compras.bandeja_compras',
        ]);

        $nav = app(NavigationResolver::class)->resolve($user, 'dashboard');

        $areaKeys = collect($nav['appNavigation'])->pluck('key')->values()->all();

        $this->assertSame(['compras'], $areaKeys);

        $comprasBoards = collect(collect($nav['appNavigation'])->firstWhere('key', 'compras')['items'] ?? [])
            ->pluck('label')
            ->all();

        $this->assertContains(config('access.boards.suministros'), $comprasBoards);
        $this->assertContains(config('access.boards.solicitudes_compra'), $comprasBoards);
        $this->assertContains(config('access.boards.bandeja_compras'), $comprasBoards);
        $this->assertContains(config('access.boards.ordenes_compra'), $comprasBoards);
    }

    public function test_compras_provider_user_sees_proveedores_board_not_purchase_tabs(): void
    {
        $user = User::factory()->create([
            'area_key' => 'compras',
            'must_change_password' => false,
        ]);
        $user->givePermissionTo('purchase.providers.view');

        $nav = app(NavigationResolver::class)->resolve($user, 'purchase-requests.providers.index', 'compras');

        $areaKeys = collect($nav['appNavigation'])->pluck('key')->values()->all();
        $this->assertSame(['compras'], $areaKeys);

        $comprasBoards = collect(collect($nav['appNavigation'])->firstWhere('key', 'compras')['items'] ?? [])
            ->pluck('label')
            ->all();

        $this->assertContains(config('access.boards.proveedores'), $comprasBoards);
        $this->assertNotContains(config('access.boards.solicitudes_compra'), $comprasBoards);

        $activeTab = collect($nav['currentModuleTabs'])->firstWhere('active', true);
        $this->assertSame(config('access.boards.proveedores'), $activeTab['label'] ?? null);
    }

    public function test_compras_analyst_default_purchase_board_url_is_first_solicitud_tab(): void
    {
        $user = User::factory()->create([
            'area_key' => 'compras',
            'must_change_password' => false,
        ]);
        $user->givePermissionTo([
            'purchase.tab.create',
            'purchase.tab.my_requests',
            'purchase.tab.processing',
            'view.board.compras.solicitudes_compra',
        ]);

        $this->assertFalse($user->purchaseBoardTabsFor('compras')->contains('bandeja_compras'));
        $this->assertSame(
            route('purchase-requests.create', ['module' => 'compras']),
            $user->defaultPurchaseBoardUrl('compras'),
        );
    }

    public function test_gh_operator_does_not_see_requisiciones_in_other_areas(): void
    {
        $user = User::factory()->create([
            'area_key' => 'gestion_humana',
            'must_change_password' => false,
        ]);
        $user->givePermissionTo([
            'requisitions.tab.gestion',
            'view.board.gestion_humana.requisiciones',
            'view.board.operaciones.requisiciones',
            'view.board.comercial.requisiciones',
        ]);

        $nav = app(NavigationResolver::class)->resolve($user, 'dashboard');

        $this->assertSame(1, $this->countBoardInNavigation($nav, 'requisiciones'));
        $this->assertContains('gestion_humana', collect($nav['appNavigation'])->pluck('key')->all());
        $this->assertNotContains('operaciones', collect($nav['appNavigation'])->pluck('key')->all());
    }

    public function test_authenticated_layout_shows_sidebar_session_footer(): void
    {
        $user = User::factory()->create([
            'name' => 'Ana Sidebar',
            'area_key' => 'operaciones',
            'must_change_password' => false,
        ]);
        $user->assignRole('usuario');

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('app-sidebar-footer', false)
            ->assertSee('Ana Sidebar')
            ->assertSee('Operaciones')
            ->assertSee('Usuario')
            ->assertSee('Cerrar sesión')
            ->assertSee(config('app.name').' Logo', false);
    }

    /**
     * @param  array<string, mixed>  $nav
     */
    private function countBoardInNavigation(array $nav, string $boardKey): int
    {
        $label = config("access.boards.{$boardKey}");

        return collect($nav['appNavigation'])
            ->flatMap(function (array $module): array {
                $items = $module['items'] ?? [];

                return $items instanceof Collection ? $items->all() : $items;
            })
            ->filter(fn (array $item): bool => ($item['label'] ?? '') === $label)
            ->count();
    }
}
