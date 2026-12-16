<?php

namespace Tests\Feature;

use App\Mail\UserWelcomeMail;
use App\Models\User;
use App\Services\Admin\UserPermissionFormBuilder;
use App\Services\Admin\UserPermissionValidator;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_admin_can_create_a_user(): void
    {
        Mail::fake();

        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@sjseguridad.local'))->firstOrFail();
        $admin->update(['must_change_password' => false]);

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Usuario Operativo',
            'document_number' => '1234567890',
            'email' => 'operativo@example.com',
            'role' => 'usuario',
            'is_active' => '1',
            'must_change_password' => '1',
            'permissions' => ['view.area.gestion_humana', 'view.board.gestion_humana.dashboard'],
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseHas('users', [
            'email' => 'operativo@example.com',
            'document_number' => '1234567890',
            'is_active' => true,
            'must_change_password' => true,
        ]);

        $createdUser = User::query()->where('email', 'operativo@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('1234567890', $createdUser->password));

        Mail::assertSent(UserWelcomeMail::class, function (UserWelcomeMail $mail) use ($createdUser): bool {
            return $mail->hasTo($createdUser->email)
                && $mail->temporaryPassword === '1234567890';
        });
    }

    public function test_non_admin_cannot_access_user_management(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('admin.users.index'));

        $response->assertForbidden();
    }

    public function test_admin_sees_sidebar_modules_and_horizontal_tabs_by_permission(): void
    {
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@sjseguridad.local'))->firstOrFail();
        $admin->update(['must_change_password' => false]);

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertOk();
        $response->assertSee('Procesos');
        $response->assertSee('Administración');
        $response->assertSee('Usuarios');
        $response->assertSee('aria-label="Nuevo usuario"', false);
        $response->assertDontSee('>Nuevo usuario<', false);
        // El listado auto-selecciona el primer usuario: el lápiz queda activo.
        $response->assertSee('aria-label="Editar usuario"', false);
    }

    public function test_users_index_shows_edit_icon_when_user_selected(): void
    {
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@sjseguridad.local'))->firstOrFail();
        $admin->update(['must_change_password' => false]);

        $response = $this->actingAs($admin)->get(route('admin.users.index', [
            'selected' => $admin->id,
        ]));

        $response->assertOk();
        $response->assertSee('aria-label="Editar usuario"', false);
        $response->assertSee(route('admin.users.edit', $admin), false);
        $response->assertSee('aria-label="Nuevo usuario"', false);
    }

    public function test_admin_user_form_uses_area_master_detail_permissions_layout(): void
    {
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@sjseguridad.local'))->firstOrFail();
        $admin->update(['must_change_password' => false]);

        $response = $this->actingAs($admin)->get(route('admin.users.create'));

        $response->assertOk();
        $response->assertSee('Cédula');
        $response->assertSee('perm-master-detail', false);
        $response->assertSee('Solicitar en su área');
        $response->assertDontSee('Mi área base');
        $response->assertSee('Funcionalidades transversales');
        $response->assertSee('Solicitar requisiciones de personal');
        $response->assertSee('Suministros — Calidad (aprobación)');
        $response->assertSee('Suministros — Compras (catálogo)');
        $response->assertSee('Suministros — Seguimiento');
        $response->assertSee('Documentos de Calidad');
        $response->assertSee('Simulador Nómina');
        $response->assertDontSee('Biblioteca en Operaciones');
        $response->assertSee('Compras');
        $response->assertSee('Gestión Humana');
        $response->assertDontSee('Ver Suministros (Gestión Humana)');
        $response->assertSee('Ver Suministros (Compras)');
        $response->assertDontSee('Plantilla de perfil');
        $response->assertDontSee('Vista previa del menú');
        $response->assertDontSee('value="manage.requisitions"', false);
    }

    public function test_permission_form_builder_exposes_area_navigation(): void
    {
        $form = app(UserPermissionFormBuilder::class)->build();
        $navigation = $form['sections']['navigation'] ?? [];

        $this->assertNotEmpty($navigation);
        $this->assertContains('_assigned', collect($navigation)->pluck('key')->all());
        $this->assertContains('_global', collect($navigation)->pluck('key')->all());
        $this->assertContains('gestion_humana', collect($navigation)->pluck('key')->all());

        $assignedNames = collect($form['sections']['assigned_area']['permissions'] ?? [])->pluck('name');
        $globalNames = collect($form['sections']['global']['groups'] ?? [])
            ->flatMap(fn (array $group) => collect($group['permissions'] ?? [])->pluck('name'));

        $this->assertContains('purchase.tab.create', $assignedNames);
        $this->assertContains('purchase.tab.my_requests', $assignedNames);
        $this->assertNotContains('purchase.tab.create', $globalNames);
        $this->assertNotContains('purchase.tab.my_requests', $globalNames);
        $this->assertContains('purchase.tab.approval', $globalNames);
    }

    public function test_every_permission_in_admin_form_has_a_human_help_text(): void
    {
        $form = app(UserPermissionFormBuilder::class)->build();

        $permissions = collect($form['sections']['navigation'] ?? [])
            ->flatMap(fn (array $item) => collect($item['permissions'] ?? []))
            ->unique('name')
            ->values();

        $this->assertNotEmpty($permissions);

        $missing = $permissions->filter(
            fn (array $perm) => blank($perm['help'] ?? null) || $perm['help'] === $perm['name']
        );

        $this->assertTrue(
            $missing->isEmpty(),
            'Permisos sin explicación: '.$missing->pluck('name')->implode(', ')
        );
    }

    public function test_permission_form_builder_exposes_nomina_module_in_global_groups(): void
    {
        $form = app(UserPermissionFormBuilder::class)->build();

        $nominaGroup = collect($form['sections']['global']['groups'] ?? [])
            ->firstWhere('key', 'nomina');

        $this->assertNotNull($nominaGroup, 'El grupo Simulador Nómina debe existir en funcionalidades transversales.');
        $this->assertSame('Simulador Nómina', $nominaGroup['label']);

        $names = collect($nominaGroup['permissions'])->pluck('name')->all();

        $this->assertSame([
            'nomina.view',
            'nomina.validar',
            'nomina.parametros.edit',
            'nomina.exportar',
            'nomina.liquidar',
        ], $names);
    }

    public function test_permission_form_builder_lists_global_requisition_actions_once(): void
    {
        $form = app(UserPermissionFormBuilder::class)->build();
        $requisitionGroup = collect($form['sections']['global']['groups'] ?? [])
            ->firstWhere('key', 'requisitions');

        $this->assertNotNull($requisitionGroup);
        $names = collect($requisitionGroup['permissions'])->pluck('name')->all();
        $this->assertContains('requisitions.tab.gestion', $names);
        $this->assertContains('manage.requisition.parameters', $names);
        $this->assertContains('requisitions.approve.management', $names);
        $this->assertCount(5, $names);
    }

    public function test_user_with_board_permission_sees_its_module_and_tab(): void
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->assignRole('usuario');
        $user->givePermissionTo('view.board.gestion_humana.dashboard');

        // FEAT-046: board dashboard GH redirige al informe de área (ya no al placeholder).
        $this->actingAs($user)
            ->get(route('dashboard', ['module' => 'gestion_humana', 'board' => 'dashboard']))
            ->assertRedirect(route('gestion-humana.dashboard'));

        $this->actingAs($user)
            ->get(route('gestion-humana.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard de Gestión Humana', false);
    }

    public function test_user_without_module_query_is_redirected_to_first_authorized_board(): void
    {
        $user = User::factory()->create();
        $user->assignRole('usuario');
        $user->givePermissionTo('view.board.gestion_humana.dashboard');

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertRedirect(route('dashboard', [
            'module' => 'gestion_humana',
            'board' => 'dashboard',
        ]));
    }

    public function test_user_with_assigned_area_gets_default_documents_board(): void
    {
        $user = User::factory()->create([
            'area_key' => 'gestion_humana',
            'must_change_password' => false,
        ]);
        $user->assignRole('usuario');

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertRedirect(route('quality-documents.library.index', ['module' => 'gestion_humana']));
    }

    public function test_admin_user_index_lists_only_active_users_by_default(): void
    {
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@sjseguridad.local'))->firstOrFail();
        $admin->update(['must_change_password' => false]);

        $activeUser = User::factory()->create([
            'name' => 'Usuario Activo Visible',
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $activeUser->assignRole('usuario');

        $inactiveUser = User::factory()->create([
            'name' => 'Usuario Inactivo Oculto',
            'must_change_password' => false,
            'is_active' => false,
        ]);
        $inactiveUser->assignRole('usuario');

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertOk();
        $response->assertSee('Usuario Activo Visible');
        $response->assertDontSee('Usuario Inactivo Oculto');
    }

    public function test_admin_user_index_can_include_inactive_users_with_checkbox_filter(): void
    {
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@sjseguridad.local'))->firstOrFail();
        $admin->update(['must_change_password' => false]);

        $inactiveUser = User::factory()->create([
            'name' => 'Usuario Inactivo Visible',
            'must_change_password' => false,
            'is_active' => false,
        ]);
        $inactiveUser->assignRole('usuario');

        $response = $this->actingAs($admin)->get(route('admin.users.index', [
            'include_inactive' => '1',
        ]));

        $response->assertOk();
        $response->assertSee('Mostrar usuarios inactivos');
        $response->assertSee('Usuario Inactivo Visible');
    }

    public function test_permission_validator_warns_when_compras_catalog_lacks_supply_board(): void
    {
        $warnings = app(UserPermissionValidator::class)->warnings('compras', [
            'supply.tab.catalog',
        ]);

        $this->assertContains('Marcó acciones de catálogo de Suministros (Compras), pero no habilitó ver Suministros en el menú de ninguna área.', $warnings);
    }

    public function test_admin_user_index_shows_access_summary_for_super_admin(): void
    {
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@sjseguridad.local'))->firstOrFail();
        $admin->update(['must_change_password' => false]);

        $response = $this->actingAs($admin)->get(route('admin.users.index', ['selected' => $admin->id]));

        $response->assertOk();
        $response->assertSee('El rol super-admin otorga acceso total al sistema');
        $response->assertSee('id="user-list-item-'.$admin->id.'"', false);
        $response->assertSee('data-edit-url="'.route('admin.users.edit', $admin).'"', false);
        $response->assertSee('users-list-item--active', false);
        $response->assertSee('admin-users-list-scroll', false);
    }

    public function test_admin_user_index_shows_flat_assigned_permissions_without_section_groups(): void
    {
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@sjseguridad.local'))->firstOrFail();
        $admin->update(['must_change_password' => false]);

        $user = User::factory()->create([
            'must_change_password' => false,
            'area_key' => 'operaciones',
        ]);
        $user->assignRole('usuario');
        $user->syncPermissions([
            'requisitions.tab.solicitar',
            'requisitions.tab.gestion',
            'view.board.gestion_humana.requisiciones',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.index', ['selected' => $user->id]));

        $response->assertOk();
        $response->assertSee('Permisos asignados');
        $response->assertSee('Solicitar requisiciones de personal');
        $response->assertSee('Requisiciones: Gestión de Solicitudes');
        $response->assertSee('Ver Requisiciones (Gestión Humana)');
        $response->assertDontSee('Transversales');
        $response->assertDontSee('Otras áreas');
        $response->assertDontSee('En su área');
    }

    public function test_admin_can_update_user_permissions_without_setting_new_password(): void
    {
        $admin = User::where('email', env('ADMIN_EMAIL', 'admin@sjseguridad.local'))->firstOrFail();
        $admin->update(['must_change_password' => false]);

        $user = User::factory()->create([
            'must_change_password' => false,
        ]);
        $user->assignRole('usuario');

        $response = $this->actingAs($admin)->patch(route('admin.users.update', $user), [
            'name' => $user->name,
            'document_number' => $user->document_number,
            'email' => $user->email,
            'password' => '',
            'role' => 'usuario',
            'is_active' => '1',
            'must_change_password' => '0',
            'permissions' => ['view.board.gestion_humana.dashboard'],
        ]);

        $response->assertRedirect(route('admin.users.edit', $user));
        $this->assertTrue($user->fresh()->can('view.board.gestion_humana.dashboard'));
    }
}
