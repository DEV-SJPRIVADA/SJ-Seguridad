<?php

namespace Tests\Feature\GestionHumana;

use App\Models\EmployeeFichaOperationSetting;
use App\Models\PersonalRequisition;
use App\Models\PersonalRequisitionFichaEntry;
use App\Models\RequisitionCity;
use App\Models\RequisitionClient;
use App\Models\RequisitionClientType;
use App\Models\RequisitionPosition;
use App\Models\RequisitionProgrammingType;
use App\Models\RequisitionRequestReason;
use App\Models\RequisitionUniform;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EmployeeFichaMasivosPayload;
use Tests\TestCase;

/**
 * Segundo parámetro: ficha completa para la carta de Pendientes y salida de cola al generarla.
 */
class EmployeeFichaContractPolicyTest extends TestCase
{
    use EmployeeFichaMasivosPayload;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        PermissionCatalog::sync();
        $this->seedFe028CatalogFixtures();
    }

    public function test_store_keeps_pending_when_contract_requires_complete_ficha(): void
    {
        EmployeeFichaOperationSetting::singleton()->update([
            'contract_requires_complete_ficha' => true,
        ]);

        $manager = $this->manager();
        $entry = $this->createPendingEntry('930000001', 'Pendiente Carta');

        $this->actingAs($manager)
            ->post(route('gestion-humana.ficha-empleados.employees.store'), array_merge(
                $this->masivosCorePayload([
                    'first_surname' => 'Pendiente',
                    'first_name' => 'Carta',
                ]),
                [
                    'ficha_entry_id' => $entry->id,
                    'hired_document' => '930000001',
                    'hired_full_name' => 'Pendiente Carta',
                    'document_type' => 'C',
                ],
            ))
            ->assertRedirect(route('gestion-humana.ficha-empleados.employees.index', ['estado' => 'pendientes']))
            ->assertSessionHas('status');

        $entry->refresh();
        $this->assertNull($entry->moved_to_ficha_at);
        $this->assertSame('PENDIENTE CARTA', $entry->hired_full_name);
        $this->assertSame('PENDIENTE', $entry->profile?->first_surname);
        $this->assertSame('CC01', $entry->profile?->cost_center_code);
    }

    public function test_store_still_promotes_when_flag_is_off(): void
    {
        $this->assertFalse(EmployeeFichaOperationSetting::contractRequiresCompleteFicha());

        $manager = $this->manager();
        $entry = $this->createPendingEntry('930000002', 'Sale De Cola');

        $this->actingAs($manager)
            ->post(route('gestion-humana.ficha-empleados.employees.store'), array_merge(
                $this->masivosCorePayload(),
                [
                    'ficha_entry_id' => $entry->id,
                    'hired_document' => '930000002',
                    'hired_full_name' => 'Sale De Cola',
                    'document_type' => 'C',
                ],
            ))
            ->assertRedirect(route('gestion-humana.ficha-empleados.employees.index'));

        $entry->refresh();
        $this->assertNotNull($entry->moved_to_ficha_at);
    }

    public function test_pending_letter_icon_is_disabled_until_ficha_is_complete(): void
    {
        EmployeeFichaOperationSetting::singleton()->update([
            'contract_requires_complete_ficha' => true,
        ]);

        $manager = $this->manager();
        $entry = $this->createPendingEntry('930000003', 'Sin Ficha Completa');

        $html = $this->pendingActionsHtml($manager);

        $this->assertStringContainsString('cursos-catalogo-page__icon-btn--disabled', $html);
        $this->assertStringContainsString('Complete la ficha', $html);
        $this->assertStringNotContainsString(
            'href="'.e(route('gestion-humana.ficha-empleados.employees.contratacion.quick', $entry)).'"',
            $html,
        );
    }

    public function test_pending_letter_icon_enables_after_complete_ficha_is_saved(): void
    {
        EmployeeFichaOperationSetting::singleton()->update([
            'contract_requires_complete_ficha' => true,
        ]);

        $manager = $this->manager();
        $entry = $this->createPendingEntry('930000004', 'Ficha Completa');

        $this->actingAs($manager)
            ->post(route('gestion-humana.ficha-empleados.employees.store'), array_merge(
                $this->masivosCorePayload(),
                [
                    'ficha_entry_id' => $entry->id,
                    'hired_document' => '930000004',
                    'hired_full_name' => 'Ficha Completa',
                    'document_type' => 'C',
                ],
            ))
            ->assertSessionHasNoErrors();

        $entry->refresh();
        $this->assertNull($entry->moved_to_ficha_at);

        $html = $this->pendingActionsHtml($manager);

        $this->assertStringNotContainsString('cursos-catalogo-page__icon-btn--disabled', $html);
        $this->assertStringContainsString(
            route('gestion-humana.ficha-empleados.employees.contratacion.quick', $entry),
            $html,
        );
        $this->assertStringContainsString('Carta de contratación', $html);
    }

    private function manager(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->assignRole('usuario');
        $user->givePermissionTo('ficha_empleados.manage');

        return $user;
    }

    private function pendingActionsHtml(User $manager): string
    {
        $response = $this->actingAs($manager)
            ->getJson(route('gestion-humana.ficha-empleados.employees.datatable', [
                'estado' => 'pendientes',
                'draw' => 1,
                'start' => 0,
                'length' => 25,
            ]));

        $response->assertOk();

        return collect($response->json('data'))
            ->map(fn (array $row): string => (string) ($row[8] ?? ''))
            ->implode(' ');
    }

    private function createPendingEntry(string $document, string $name): PersonalRequisitionFichaEntry
    {
        return PersonalRequisitionFichaEntry::query()->create([
            'personal_requisition_id' => $this->createRequisition('REQ-CTR-'.substr($document, -4))->id,
            'hired_document' => $document,
            'hired_full_name' => $name,
            'moved_to_ficha_at' => null,
        ]);
    }

    private function createRequisition(string $code): PersonalRequisition
    {
        $requester = User::factory()->create(['must_change_password' => false]);

        return PersonalRequisition::query()->create([
            'code' => $code,
            'requested_by' => $requester->id,
            'request_date' => now()->toDateString(),
            'leader_name' => $requester->name,
            'requesting_area_key' => 'gestion_humana',
            'position_id' => RequisitionPosition::query()->firstOrFail()->id,
            'sex' => 'masculino',
            'quantity' => 1,
            'operating_area_key' => 'gestion_humana',
            'request_reason_id' => RequisitionRequestReason::query()->firstOrFail()->id,
            'client_id' => RequisitionClient::query()->firstOrFail()->id,
            'city_id' => RequisitionCity::query()->firstOrFail()->id,
            'client_type_id' => RequisitionClientType::query()->firstOrFail()->id,
            'programming_type_id' => RequisitionProgrammingType::query()->firstOrFail()->id,
            'uniform_id' => RequisitionUniform::query()->firstOrFail()->id,
            'required_profile' => 'Perfil de prueba política de carta.',
            'service_structure' => 'Turno de prueba política de carta.',
            'cost_center' => 'CC-CTR',
            'status' => PersonalRequisition::STATUS_CONTRATADO,
            'status_changed_at' => now(),
        ]);
    }
}
