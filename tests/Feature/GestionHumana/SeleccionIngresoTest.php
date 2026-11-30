<?php

namespace Tests\Feature\GestionHumana;

use App\Models\CommercialClient;
use App\Models\EmployeeFichaProfile;
use App\Models\PayrollCatalogItem;
use App\Models\RequisitionUniform;
use App\Models\SeleccionIngreso;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeleccionIngresoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        PermissionCatalog::sync();
    }

    public function test_store_creates_ingreso_with_required_fields(): void
    {
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);

        $this->actingAs($editor)
            ->post(route('gestion-humana.seleccion.ingresos.store'), $payload)
            ->assertRedirect(route('gestion-humana.seleccion.ingresos'));

        $this->assertDatabaseHas('seleccion_ingresos', [
            'document_number' => $payload['document_number'],
            'full_name' => $payload['full_name'],
            'email' => $payload['email'],
            'city_code' => $payload['city_code'],
            'position_code' => $payload['position_code'],
            'blood_type_code' => $payload['blood_type_code'],
            'responsable_user_id' => $payload['responsable_user_id'],
        ]);

        $row = SeleccionIngreso::query()->where('document_number', $payload['document_number'])->first();
        $this->assertNotNull($row);
        $this->assertSame('Cali', $row->city_name);
        $this->assertSame('Vigilante', $row->position_name);
        $this->assertSame('O+', $row->blood_type_name);
        $this->assertSame('EN PROCESO', $row->estado_name);
        $this->assertNotNull($row->fecha_asistencia);
        $this->assertSame('Jefe Operativo Test', $row->jefe_ope);
        $this->assertSame('Asistió a examen médico', $row->observaciones);
    }

    public function test_referido_is_optional_on_store_and_update(): void
    {
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);
        unset($payload['referido']);

        $this->actingAs($editor)
            ->post(route('gestion-humana.seleccion.ingresos.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('gestion-humana.seleccion.ingresos'));

        $row = SeleccionIngreso::query()->where('document_number', $payload['document_number'])->firstOrFail();
        $this->assertSame('', $row->referido);

        $row->update(['referido' => 'ANTERIOR']);

        $this->actingAs($editor)
            ->patch(route('gestion-humana.seleccion.ingresos.update', $row), [
                ...$payload,
                'referido' => '',
                'confirm_duplicate' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('', $row->fresh()->referido);
    }

    public function test_email_jefe_ope_and_reemplaza_a_are_optional(): void
    {
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);
        unset($payload['email'], $payload['jefe_ope_code'], $payload['reemplaza_a']);

        $this->actingAs($editor)
            ->post(route('gestion-humana.seleccion.ingresos.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('gestion-humana.seleccion.ingresos'));

        $row = SeleccionIngreso::query()->where('document_number', $payload['document_number'])->firstOrFail();
        $this->assertSame('', $row->email);
        $this->assertSame('', $row->jefe_ope);
        $this->assertSame('', $row->reemplaza_a);
    }

    public function test_lookup_perfil_returns_name_for_reemplazo_and_requires_edit(): void
    {
        EmployeeFichaProfile::query()->create([
            'document_number' => '70112233',
            'full_name' => 'GOMEZ PEREZ CARLOS',
            'employment_status' => EmployeeFichaProfile::STATUS_DESVINCULADO,
        ]);

        $this->actingAs($this->viewerUser())
            ->getJson(route('gestion-humana.seleccion.ingresos.lookup-perfil', ['cedula' => '70112233']))
            ->assertForbidden();

        $editor = $this->editorUser();

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.seleccion.ingresos.lookup-perfil', ['cedula' => '70112233']))
            ->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('full_name', 'GOMEZ PEREZ CARLOS');

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.seleccion.ingresos.lookup-perfil', ['cedula' => '000000']))
            ->assertOk()
            ->assertJsonPath('found', false)
            ->assertJsonStructure(['message']);
    }

    public function test_datatable_actions_include_pasar_a_examen_link(): void
    {
        $editor = $this->editorUser();
        $ingreso = SeleccionIngreso::factory()->create();

        $row = $this->actingAs($editor)
            ->getJson(route('gestion-humana.seleccion.ingresos.datatable', ['draw' => 1]))
            ->assertOk()
            ->json('data.0');

        $actions = (string) end($row);
        $this->assertStringContainsString('Pasar a examen ocupacional', $actions);
        $this->assertStringContainsString(
            e(route('gestion-humana.seleccion.examenes', ['desde_ingreso' => $ingreso->id])),
            $actions,
        );
    }

    public function test_store_persists_optional_reemplaza_cedula(): void
    {
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);

        $this->actingAs($editor)
            ->post(route('gestion-humana.seleccion.ingresos.store'), [
                ...$payload,
                'reemplaza_cedula' => ' 70112233 ',
                'reemplaza_a' => 'Nombre escrito a mano',
            ])
            ->assertRedirect(route('gestion-humana.seleccion.ingresos'));

        $this->assertDatabaseHas('seleccion_ingresos', [
            'document_number' => $payload['document_number'],
            'reemplaza_cedula' => '70112233',
            'reemplaza_a' => 'Nombre escrito a mano',
        ]);
    }

    public function test_store_duplicate_requires_confirm_flag(): void
    {
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);

        SeleccionIngreso::factory()->create([
            'document_number' => $payload['document_number'],
            'commercial_client_id' => $payload['commercial_client_id'],
            'requisition_uniform_id' => $payload['requisition_uniform_id'],
            'responsable_user_id' => $payload['responsable_user_id'],
            'city_code' => $payload['city_code'],
            'city_name' => 'Cali',
            'position_code' => $payload['position_code'],
            'position_name' => 'Vigilante',
            'blood_type_code' => $payload['blood_type_code'],
            'blood_type_name' => 'O+',
        ]);

        $this->actingAs($editor)
            ->postJson(route('gestion-humana.seleccion.ingresos.store'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['confirm_duplicate', 'document_number']);

        $this->assertSame(1, SeleccionIngreso::query()->where('document_number', $payload['document_number'])->count());

        $this->actingAs($editor)
            ->post(route('gestion-humana.seleccion.ingresos.store'), [
                ...$payload,
                'confirm_duplicate' => 1,
                'full_name' => 'Segundo Registro',
            ])
            ->assertRedirect(route('gestion-humana.seleccion.ingresos'));

        $this->assertSame(2, SeleccionIngreso::query()->where('document_number', $payload['document_number'])->count());
    }

    public function test_update_and_destroy_ingreso(): void
    {
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);

        $ingreso = SeleccionIngreso::factory()->create([
            'document_number' => '111222333',
            'commercial_client_id' => $payload['commercial_client_id'],
            'requisition_uniform_id' => $payload['requisition_uniform_id'],
            'responsable_user_id' => $payload['responsable_user_id'],
            'city_code' => $payload['city_code'],
            'city_name' => 'Cali',
            'position_code' => $payload['position_code'],
            'position_name' => 'Vigilante',
            'blood_type_code' => $payload['blood_type_code'],
            'blood_type_name' => 'O+',
        ]);

        $this->actingAs($editor)
            ->patch(route('gestion-humana.seleccion.ingresos.update', $ingreso), [
                ...$payload,
                'document_number' => '111222333',
                'full_name' => 'Nombre Actualizado',
                'confirm_duplicate' => 1,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('seleccion_ingresos', [
            'id' => $ingreso->id,
            'full_name' => 'Nombre Actualizado',
        ]);

        $this->actingAs($editor)
            ->delete(route('gestion-humana.seleccion.ingresos.destroy', $ingreso))
            ->assertRedirect(route('gestion-humana.seleccion.ingresos'));

        $this->assertDatabaseMissing('seleccion_ingresos', [
            'id' => $ingreso->id,
        ]);
    }

    public function test_store_hiring_fields_optional_unless_estado_is_contratado(): void
    {
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);
        $empty = [
            'commercial_client_id' => '',
            'requisition_uniform_id' => '',
            'shirt_size' => '',
            'pants_size' => '',
            'shoes_size' => '',
            'blood_type_code' => '',
            'fecha_ingreso' => '',
        ];

        $this->actingAs($editor)
            ->post(route('gestion-humana.seleccion.ingresos.store'), [...$payload, ...$empty, 'estado_code' => 'EN_PROCESO'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('gestion-humana.seleccion.ingresos'));

        $this->assertDatabaseHas('seleccion_ingresos', [
            'document_number' => $payload['document_number'],
            'commercial_client_id' => null,
            'fecha_ingreso' => null,
            'blood_type_code' => null,
        ]);

        PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'ingreso_estado', 'code' => SeleccionIngreso::ESTADO_CONTRATADO],
            ['name' => 'CONTRATADO', 'is_active' => true, 'sort_order' => 2],
        );

        $this->actingAs($editor)
            ->post(route('gestion-humana.seleccion.ingresos.store'), [
                ...$payload,
                ...$empty,
                'document_number' => '5556667778',
                'estado_code' => SeleccionIngreso::ESTADO_CONTRATADO,
            ])
            ->assertSessionHasErrors(['commercial_client_id', 'blood_type_code', 'fecha_ingreso']);
    }

    public function test_update_allows_empty_hiring_fields_when_estado_is_not_contratado(): void
    {
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);
        $ingreso = SeleccionIngreso::factory()->create([
            'document_number' => '222333444',
            'commercial_client_id' => $payload['commercial_client_id'],
            'requisition_uniform_id' => $payload['requisition_uniform_id'],
            'responsable_user_id' => $payload['responsable_user_id'],
        ]);

        $this->actingAs($editor)
            ->patch(route('gestion-humana.seleccion.ingresos.update', $ingreso), [
                ...$payload,
                'document_number' => '222333444',
                'estado_code' => 'EN_PROCESO',
                'commercial_client_id' => '',
                'requisition_uniform_id' => '',
                'shirt_size' => '',
                'pants_size' => '',
                'shoes_size' => '',
                'blood_type_code' => '',
                'fecha_ingreso' => '',
                'confirm_duplicate' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $ingreso->refresh();
        $this->assertNull($ingreso->commercial_client_id);
        $this->assertNull($ingreso->requisition_uniform_id);
        $this->assertNull($ingreso->shirt_size);
        $this->assertNull($ingreso->blood_type_code);
        $this->assertNull($ingreso->blood_type_name);
        $this->assertNull($ingreso->fecha_ingreso);

        // El listado sigue respondiendo con los campos vacíos.
        $this->actingAs($editor)
            ->getJson(route('gestion-humana.seleccion.ingresos.datatable', ['draw' => 1]))
            ->assertOk();
    }

    public function test_update_requires_hiring_fields_when_estado_is_contratado(): void
    {
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);
        PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'ingreso_estado', 'code' => SeleccionIngreso::ESTADO_CONTRATADO],
            ['name' => 'CONTRATADO', 'is_active' => true, 'sort_order' => 2],
        );
        $ingreso = SeleccionIngreso::factory()->create([
            'document_number' => '333444555',
            'commercial_client_id' => $payload['commercial_client_id'],
            'requisition_uniform_id' => $payload['requisition_uniform_id'],
            'responsable_user_id' => $payload['responsable_user_id'],
        ]);

        $this->actingAs($editor)
            ->patch(route('gestion-humana.seleccion.ingresos.update', $ingreso), [
                ...$payload,
                'document_number' => '333444555',
                'estado_code' => SeleccionIngreso::ESTADO_CONTRATADO,
                'commercial_client_id' => '',
                'requisition_uniform_id' => '',
                'shirt_size' => '',
                'pants_size' => '',
                'shoes_size' => '',
                'blood_type_code' => '',
                'fecha_ingreso' => '',
                'confirm_duplicate' => 1,
            ])
            ->assertSessionHasErrors([
                'commercial_client_id',
                'requisition_uniform_id',
                'shirt_size',
                'pants_size',
                'shoes_size',
                'blood_type_code',
                'fecha_ingreso',
            ]);

        $this->assertNotNull($ingreso->fresh()->commercial_client_id);
    }

    public function test_datatable_requires_view_permission(): void
    {
        $user = User::factory()->create(['must_change_password' => false]);

        $this->actingAs($user)
            ->getJson(route('gestion-humana.seleccion.ingresos.datatable'))
            ->assertForbidden();

        $viewer = $this->viewerUser();

        $this->actingAs($viewer)
            ->getJson(route('gestion-humana.seleccion.ingresos.datatable', ['draw' => 1]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    public function test_datatable_orders_newest_registered_first_by_default(): void
    {
        $viewer = $this->viewerUser();

        // Registro "antiguo" con fecha de ingreso futura y registro nuevo sin fecha de ingreso:
        // el listado debe priorizar el momento de registro, no la fecha de ingreso planificada.
        $antiguo = SeleccionIngreso::factory()->create([
            'document_number' => '9000000001',
            'fecha_ingreso' => now()->addYear()->toDateString(),
        ]);
        $antiguo->forceFill(['created_at' => now()->subDays(10)])->save();

        $nuevo = SeleccionIngreso::factory()->create([
            'document_number' => '9000000002',
            'fecha_ingreso' => null,
        ]);
        $nuevo->forceFill(['created_at' => now()])->save();

        $data = $this->actingAs($viewer)
            ->getJson(route('gestion-humana.seleccion.ingresos.datatable', ['draw' => 1]))
            ->assertOk()
            ->json('data');

        $this->assertSame('9000000002', (string) ($data[0][0] ?? ''));
        $this->assertSame('9000000001', (string) ($data[1][0] ?? ''));
    }

    public function test_export_requires_view_permission(): void
    {
        $user = User::factory()->create(['must_change_password' => false]);

        $this->actingAs($user)
            ->get(route('gestion-humana.seleccion.ingresos.export'))
            ->assertForbidden();

        $viewer = $this->viewerUser();
        $payload = $this->validPayload($this->editorUser());

        SeleccionIngreso::factory()->create([
            'commercial_client_id' => $payload['commercial_client_id'],
            'requisition_uniform_id' => $payload['requisition_uniform_id'],
            'responsable_user_id' => $payload['responsable_user_id'],
            'city_code' => $payload['city_code'],
            'city_name' => 'Cali',
            'position_code' => $payload['position_code'],
            'position_name' => 'Vigilante',
            'blood_type_code' => $payload['blood_type_code'],
            'blood_type_name' => 'O+',
        ]);

        $this->actingAs($viewer)
            ->get(route('gestion-humana.seleccion.ingresos.export'))
            ->assertOk();
    }

    public function test_lookup_cedula_requires_edit_and_returns_matches(): void
    {
        $viewer = $this->viewerUser();
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);

        SeleccionIngreso::factory()->create([
            'document_number' => '99887766',
            'commercial_client_id' => $payload['commercial_client_id'],
            'requisition_uniform_id' => $payload['requisition_uniform_id'],
            'responsable_user_id' => $payload['responsable_user_id'],
            'city_code' => $payload['city_code'],
            'city_name' => 'Cali',
            'position_code' => $payload['position_code'],
            'position_name' => 'Vigilante',
            'blood_type_code' => $payload['blood_type_code'],
            'blood_type_name' => 'O+',
        ]);

        $this->actingAs($viewer)
            ->getJson(route('gestion-humana.seleccion.ingresos.lookup-cedula', ['cedula' => '99887766']))
            ->assertForbidden();

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.seleccion.ingresos.lookup-cedula', ['cedula' => '99887766']))
            ->assertOk()
            ->assertJsonPath('has_duplicates', true)
            ->assertJsonCount(1, 'matches');
    }

    public function test_catalog_destroy_blocked_when_blood_type_referenced(): void
    {
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);

        SeleccionIngreso::factory()->create([
            'commercial_client_id' => $payload['commercial_client_id'],
            'requisition_uniform_id' => $payload['requisition_uniform_id'],
            'responsable_user_id' => $payload['responsable_user_id'],
            'city_code' => $payload['city_code'],
            'city_name' => 'Cali',
            'position_code' => $payload['position_code'],
            'position_name' => 'Vigilante',
            'blood_type_code' => 'O+',
            'blood_type_name' => 'O+',
        ]);

        $item = PayrollCatalogItem::query()
            ->ofType('blood_type')
            ->where('code', 'O+')
            ->firstOrFail();

        $this->actingAs($editor)
            ->delete(route('gestion-humana.seleccion.catalogos.destroy', [
                'type' => 'blood_type',
                'item' => $item->id,
            ]))
            ->assertRedirect(route('gestion-humana.seleccion.catalogos', ['catalog' => 'blood_type']))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('payroll_catalog_items', [
            'id' => $item->id,
            'code' => 'O+',
        ]);
    }

    public function test_catalog_destroy_blocked_when_ingreso_estado_referenced(): void
    {
        $editor = $this->editorUser();
        $payload = $this->validPayload($editor);

        SeleccionIngreso::factory()->create([
            'estado_code' => $payload['estado_code'],
            'estado_name' => 'EN PROCESO',
            'commercial_client_id' => $payload['commercial_client_id'],
            'requisition_uniform_id' => $payload['requisition_uniform_id'],
            'responsable_user_id' => $payload['responsable_user_id'],
            'city_code' => $payload['city_code'],
            'city_name' => 'Cali',
            'position_code' => $payload['position_code'],
            'position_name' => 'Vigilante',
            'blood_type_code' => $payload['blood_type_code'],
            'blood_type_name' => 'O+',
        ]);

        $item = PayrollCatalogItem::query()
            ->ofType('ingreso_estado')
            ->where('code', $payload['estado_code'])
            ->firstOrFail();

        $this->actingAs($editor)
            ->delete(route('gestion-humana.seleccion.catalogos.destroy', [
                'type' => 'ingreso_estado',
                'item' => $item->id,
            ]))
            ->assertRedirect(route('gestion-humana.seleccion.catalogos', ['catalog' => 'ingreso_estado']))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('payroll_catalog_items', [
            'id' => $item->id,
            'code' => $payload['estado_code'],
        ]);
    }

    private function editorUser(): User
    {
        $user = User::factory()->create([
            'must_change_password' => false,
            'is_active' => true,
            'area_key' => 'gestion_humana',
        ]);
        $user->givePermissionTo([
            'view.board.gestion_humana.seleccion',
            'seleccion.view',
            'seleccion.edit',
            'requisitions.selection_officer',
        ]);

        return $user;
    }

    private function viewerUser(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo([
            'view.board.gestion_humana.seleccion',
            'seleccion.view',
        ]);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(User $responsable): array
    {
        $city = PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'city', 'code' => 'CALI'],
            ['name' => 'Cali', 'is_active' => true, 'sort_order' => 1],
        );
        $position = PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'position', 'code' => 'VIG'],
            ['name' => 'Vigilante', 'is_active' => true, 'sort_order' => 1],
        );
        $blood = PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'blood_type', 'code' => 'O+'],
            ['name' => 'O+', 'is_active' => true, 'sort_order' => 1],
        );
        $estado = PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'ingreso_estado', 'code' => 'EN_PROCESO'],
            ['name' => 'EN PROCESO', 'is_active' => true, 'sort_order' => 1],
        );
        $jefeOperativo = PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'jefe_operativo', 'code' => 'JEFE_OPE_TEST'],
            ['name' => 'Jefe Operativo Test', 'is_active' => true, 'sort_order' => 1],
        );

        $client = CommercialClient::query()->firstOrCreate(
            ['nit' => '900555001-1'],
            ['name' => 'Cliente Ingreso Test', 'city' => 'Cali'],
        );

        $uniform = RequisitionUniform::query()->where('is_active', true)->first()
            ?? RequisitionUniform::query()->create([
                'name' => 'Dotación test ingreso',
                'is_active' => true,
                'sort_order' => 99,
            ]);

        return [
            'document_number' => '1234567890',
            'full_name' => 'Perez Juan',
            'email' => 'juan.perez@example.com',
            'phone' => '3001234567',
            'city_code' => $city->code,
            'position_code' => $position->code,
            'commercial_client_id' => $client->id,
            'shirt_size' => 'M',
            'pants_size' => '32',
            'shoes_size' => '40',
            'requisition_uniform_id' => $uniform->id,
            'fecha_ingreso' => '2026-09-22',
            'fecha_asistencia' => '2026-09-24',
            'estado_code' => $estado->code,
            'blood_type_code' => $blood->code,
            'reemplaza_a' => 'N/A',
            'responsable_user_id' => $responsable->id,
            'referido' => 'N/A',
            'jefe_ope_code' => $jefeOperativo->code,
            'observaciones' => 'Asistió a examen médico',
        ];
    }
}
