<?php

namespace Tests\Feature\Calidad;

use App\Models\ServicioClienteCategoria;
use App\Models\ServicioClienteFuente;
use App\Models\ServicioClienteProceso;
use App\Models\ServicioClienteTipologia;
use App\Models\User;
use App\Services\Access\ServicioClienteAccessService;
use App\Support\PermissionCatalog;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ServicioClienteBoardAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        PermissionCatalog::sync();
    }

    public function test_permissions_exist_only_for_calidad(): void
    {
        $names = PermissionCatalog::configuredNames();

        $this->assertTrue($names->contains('view.board.calidad.servicio_cliente'));
        $this->assertTrue($names->contains('servicio_cliente.fo_gi_22.view'));
        $this->assertTrue($names->contains('servicio_cliente.fo_gi_22.edit'));
        $this->assertTrue($names->contains('servicio_cliente.fo_gi_22.delete'));
        $this->assertTrue($names->contains('servicio_cliente.fo_gi_22.import'));
        $this->assertTrue($names->contains('servicio_cliente.parameters.edit'));
        $this->assertFalse($names->contains('view.board.gestion_humana.servicio_cliente'));
        $this->assertSame('Servicio al cliente', config('access.boards.servicio_cliente'));
        $this->assertSame('calidad', config('access.board_canonical_areas.servicio_cliente.home'));
        $this->assertSame('Servicio al cliente', config('audit.modules.servicio_cliente.label'));
    }

    public function test_edit_does_not_imply_delete_or_import(): void
    {
        $servicio = app(ServicioClienteAccessService::class);

        $editor = $this->userWith([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.fo_gi_22.view',
            'servicio_cliente.fo_gi_22.edit',
        ]);

        $this->assertTrue($servicio->canEditFoGi22($editor));
        $this->assertFalse($servicio->canDeleteFoGi22($editor));
        $this->assertFalse($servicio->canImportFoGi22($editor));

        // Eliminar y cargar masivamente no abren la edición del formulario.
        $borrador = $this->userWith([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.fo_gi_22.delete',
        ]);
        $this->assertTrue($servicio->canDeleteFoGi22($borrador));
        $this->assertTrue($servicio->canViewFoGi22($borrador));
        $this->assertFalse($servicio->canEditFoGi22($borrador));
        $this->assertFalse($servicio->canImportFoGi22($borrador));

        $importador = $this->userWith([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.fo_gi_22.import',
        ]);
        $this->assertTrue($servicio->canImportFoGi22($importador));
        $this->assertTrue($servicio->canViewFoGi22($importador));
        $this->assertFalse($servicio->canEditFoGi22($importador));
        $this->assertFalse($servicio->canDeleteFoGi22($importador));
    }

    public function test_catalog_seed(): void
    {
        $this->assertSame(4, ServicioClienteTipologia::query()->count());
        $this->assertTrue(ServicioClienteTipologia::query()->where('code', 'PETICION')->where('name', 'PETICIÓN')->exists());
        $this->assertSame(5, ServicioClienteFuente::query()->count());
        $this->assertSame(0, ServicioClienteCategoria::query()->count());
        // Responsable dejó de ser catálogo: se captura como texto en el caso.
        $this->assertFalse(Schema::hasTable('servicio_cliente_responsables'));
        $this->assertFalse(Schema::hasColumn('servicio_cliente_casos', 'responsable_id'));
        $this->assertTrue(Schema::hasColumn('servicio_cliente_casos', 'responsable'));
        // Procesos: nacen con los procesos que ya existen en el sistema.
        $this->assertTrue(ServicioClienteProceso::query()->where('code', 'GESTION_HUMANA')->exists());
        $this->assertGreaterThan(0, ServicioClienteProceso::query()->count());
    }

    public function test_guest_routes_are_forbidden_without_permission(): void
    {
        $user = User::factory()->create(['must_change_password' => false]);

        $this->actingAs($user)->get(route('calidad.servicio-cliente.index'))->assertForbidden();
        $this->actingAs($user)->get(route('calidad.servicio-cliente.dashboard'))->assertForbidden();
        $this->actingAs($user)->get(route('calidad.servicio-cliente.fo-gi-22.index'))->assertForbidden();
        $this->actingAs($user)->get(route('calidad.servicio-cliente.catalogos'))->assertForbidden();
    }

    public function test_viewer_sees_dashboard_and_list_not_catalogs(): void
    {
        $viewer = $this->userWith([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.fo_gi_22.view',
        ]);

        $this->assertSame(['dashboard', 'fo_gi_22'], app(ServicioClienteAccessService::class)->visibleTabsFor($viewer));
        $this->assertSame(route('calidad.servicio-cliente.dashboard'), $viewer->defaultServicioClienteBoardUrl());

        $this->actingAs($viewer)->get(route('calidad.servicio-cliente.dashboard'))->assertOk();
        $this->actingAs($viewer)->get(route('calidad.servicio-cliente.fo-gi-22.index'))->assertOk();
        $this->actingAs($viewer)->get(route('calidad.servicio-cliente.fo-gi-22.create'))->assertForbidden();
        $this->actingAs($viewer)->get(route('calidad.servicio-cliente.catalogos'))->assertForbidden();
    }

    public function test_administrador_role_receives_the_package(): void
    {
        $admin = User::factory()->create(['must_change_password' => false]);
        $admin->assignRole('administrador');

        $this->assertTrue($admin->can('view.board.calidad.servicio_cliente'));
        $this->assertTrue($admin->can('servicio_cliente.fo_gi_22.edit'));
        $this->assertTrue($admin->can('servicio_cliente.parameters.edit'));
    }

    public function test_catalog_screen_lists_id_and_name_and_creates_without_code(): void
    {
        $user = $this->userWith([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.parameters.edit',
        ]);

        $this->actingAs($user)
            ->get(route('calidad.servicio-cliente.catalogos', ['catalog' => 'tipologias']))
            ->assertOk()
            ->assertSee('Id')
            ->assertSee('Nombre')
            ->assertSee('PETICIÓN')
            ->assertDontSee('Código')
            ->assertDontSee('>Orden<', false);

        $this->actingAs($user)
            ->post(route('calidad.servicio-cliente.catalogos.store', 'categorias'), [
                'name' => 'servicio al cliente',
                'is_active' => '1',
            ])
            ->assertRedirect(route('calidad.servicio-cliente.catalogos', ['catalog' => 'categorias']));

        $item = ServicioClienteCategoria::query()->where('name', 'SERVICIO AL CLIENTE')->first();
        $this->assertNotNull($item);
        $code = $item->code;
        $this->assertNotSame('', $code);

        $this->actingAs($user)
            ->patch(route('calidad.servicio-cliente.catalogos.update', ['categorias', $item]), [
                'name' => 'servicio nacional',
                'is_active' => '1',
            ])
            ->assertRedirect();

        $item->refresh();
        $this->assertSame('SERVICIO NACIONAL', $item->name);
        $this->assertSame($code, $item->code);

        // «Responsable» ya no es catálogo: la ruta y el tablero no lo exponen.
        $this->actingAs($user)
            ->post(route('calidad.servicio-cliente.catalogos.store', 'responsables'), ['name' => 'X'])
            ->assertNotFound();

        $this->actingAs($user)
            ->get(route('calidad.servicio-cliente.catalogos'))
            ->assertOk()
            ->assertDontSee('Responsable');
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
}
