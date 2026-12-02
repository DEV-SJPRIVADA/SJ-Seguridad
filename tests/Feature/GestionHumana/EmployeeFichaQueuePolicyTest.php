<?php

namespace Tests\Feature\GestionHumana;

use App\Models\EmployeeFichaOperationSetting;
use App\Models\EmployeeFichaProfile;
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
use App\Services\GestionHumana\EmployeeCursoPendingService;
use App\Services\GestionHumana\MtSt04ValidacionesService;
use App\Support\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Parámetro de apertura de colas de Gestión Humana: cuándo se habilitan
 * cursos, acreditaciones y psicofísicos, y quién puede moverlo.
 */
class EmployeeFichaQueuePolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        PermissionCatalog::sync();
    }

    public function test_default_requires_ficha_and_hides_pending_person_from_queues(): void
    {
        $this->assertTrue(EmployeeFichaOperationSetting::queuesRequireFicha());
        $this->assertFalse(EmployeeFichaOperationSetting::contractRequiresCompleteFicha());

        $pending = $this->createEntry('920000001', 'Pendiente Cola', movedToFicha: false);
        $this->enqueueCurso($pending);

        $this->assertSame(0, app(EmployeeCursoPendingService::class)->countPendingActivos());
        $this->assertCount(0, app(EmployeeCursoPendingService::class)->listPendingActivos());
        $this->assertSame(0, app(MtSt04ValidacionesService::class)->filteredQuery([])->count());
    }

    public function test_moving_to_ficha_opens_queues_without_reprocessing(): void
    {
        $pending = $this->createEntry('920000002', 'Pendiente Abre', movedToFicha: false);
        $this->enqueueCurso($pending);

        $this->assertSame(0, app(EmployeeCursoPendingService::class)->countPendingActivos());

        // Guardar «Gestionar empleado» marca moved_to_ficha_at: la misma fila se muestra.
        $pending->update(['moved_to_ficha_at' => now()]);

        $this->assertSame(1, app(EmployeeCursoPendingService::class)->countPendingActivos());
        $this->assertSame(1, app(MtSt04ValidacionesService::class)->filteredQuery([])->count());
        $this->assertDatabaseCount('employee_curso_pending', 1);
    }

    public function test_disabling_parameter_shows_pending_person_again_immediately(): void
    {
        $pending = $this->createEntry('920000003', 'Pendiente Revierte', movedToFicha: false);
        $this->enqueueCurso($pending);

        $this->assertSame(0, app(EmployeeCursoPendingService::class)->countPendingActivos());

        EmployeeFichaOperationSetting::singleton()->update(['queues_require_ficha' => false]);

        // Sin reencolar ni tocar datos: la cola vuelve a mostrarla.
        $this->assertSame(1, app(EmployeeCursoPendingService::class)->countPendingActivos());
        $this->assertSame(1, app(MtSt04ValidacionesService::class)->filteredQuery([])->count());
    }

    public function test_toggle_does_not_delete_queue_rows_or_close_periods(): void
    {
        $pending = $this->createEntry('920000004', 'Pendiente Intacto', movedToFicha: true);
        $this->enqueueCurso($pending);

        EmployeeFichaOperationSetting::singleton()->update(['queues_require_ficha' => false]);
        EmployeeFichaOperationSetting::singleton()->update(['queues_require_ficha' => true]);

        $this->assertDatabaseCount('employee_curso_pending', 1);
        $this->assertDatabaseHas('personal_requisition_ficha_entries', [
            'id' => $pending->id,
            'moved_to_ficha_at' => $pending->moved_to_ficha_at?->toDateTimeString(),
        ]);
    }

    public function test_policy_permission_required_to_move_switch(): void
    {
        $manager = $this->userWith(['ficha_empleados.manage']);
        $policy = $this->userWith(['ficha_empleados.policy', 'view.board.gestion_humana.ficha_empleados']);
        $admin = $this->userWith(['manage.users']);

        $this->actingAs($manager)
            ->patch(route('gestion-humana.ficha-empleados.catalogs.policy.update'), ['queues_require_ficha' => 0])
            ->assertForbidden();

        $this->actingAs($admin)
            ->patch(route('gestion-humana.ficha-empleados.catalogs.policy.update'), [
                'queues_require_ficha' => 1,
                'contract_requires_complete_ficha' => 0,
            ])
            ->assertRedirect();

        $this->actingAs($policy)
            ->patch(route('gestion-humana.ficha-empleados.catalogs.policy.update'), [
                'queues_require_ficha' => 0,
                'contract_requires_complete_ficha' => 0,
            ])
            ->assertRedirect();

        $this->assertFalse(EmployeeFichaOperationSetting::queuesRequireFicha());
        $this->assertFalse(EmployeeFichaOperationSetting::contractRequiresCompleteFicha());
    }

    public function test_policy_user_can_enable_contract_requires_complete_ficha(): void
    {
        $policy = $this->userWith(['ficha_empleados.policy', 'view.board.gestion_humana.ficha_empleados']);

        $this->actingAs($policy)
            ->patch(route('gestion-humana.ficha-empleados.catalogs.policy.update'), [
                'queues_require_ficha' => 1,
                'contract_requires_complete_ficha' => 1,
            ])
            ->assertRedirect();

        $this->assertTrue(EmployeeFichaOperationSetting::queuesRequireFicha());
        $this->assertTrue(EmployeeFichaOperationSetting::contractRequiresCompleteFicha());
    }

    public function test_policy_user_sees_switch_but_not_payroll_catalogs(): void
    {
        $policy = $this->userWith(['ficha_empleados.policy', 'view.board.gestion_humana.ficha_empleados']);

        $response = $this->actingAs($policy)
            ->get(route('gestion-humana.ficha-empleados.catalogs.index'))
            ->assertOk()
            ->assertSee('Política de ficha')
            ->assertDontSee('Catálogos de empleados');

        $response->assertSee('Exigir que la persona esté en ficha');
        $response->assertSee('Exigir ficha completa para generar la carta');
    }

    public function test_manage_user_sees_switch_only_with_policy_permission(): void
    {
        $manager = $this->userWith(['ficha_empleados.manage']);

        $this->actingAs($manager)
            ->get(route('gestion-humana.ficha-empleados.catalogs.index'))
            ->assertOk()
            ->assertDontSee('Política de ficha')
            ->assertSee('Catálogos de empleados');
    }

    public function test_registering_curso_for_pending_person_is_rejected(): void
    {
        $editor = $this->userWith(['cursos.edit']);
        $pending = $this->createEntry('920000005', 'Pendiente Curso', movedToFicha: false);

        $this->actingAs($editor)
            ->post(route('gestion-humana.cursos.registros.store'), [
                'document_number' => '920000005',
                'full_name' => 'Pendiente Curso',
                'requires_courses' => 0,
            ])
            ->assertSessionHasErrors('document_number');

        // La protección ocurrió antes de tocar la ficha: el flag sigue en true.
        $this->assertTrue(
            (bool) EmployeeFichaProfile::query()->where('document_number', '920000005')->value('requires_courses')
        );
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWith(array $permissions): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->assignRole('usuario');
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function enqueueCurso(PersonalRequisitionFichaEntry $entry): void
    {
        app(EmployeeCursoPendingService::class)->enqueueIfEligible([
            'document_number' => (string) $entry->hired_document,
            'full_name' => (string) $entry->hired_full_name,
            'employee_ficha_profile_id' => $entry->profile?->id,
            'personal_requisition_ficha_entry_id' => $entry->id,
        ]);
    }

    private function createEntry(string $document, string $name, bool $movedToFicha): PersonalRequisitionFichaEntry
    {
        $entry = PersonalRequisitionFichaEntry::query()->create([
            'personal_requisition_id' => $this->createRequisition('REQ-POL-'.substr($document, -4))->id,
            'hired_document' => $document,
            'hired_full_name' => $name,
            'moved_to_ficha_at' => $movedToFicha ? now() : null,
        ]);

        EmployeeFichaProfile::query()->create([
            'personal_requisition_ficha_entry_id' => $entry->id,
            'document_number' => $document,
            'full_name' => $name,
            'employment_status' => EmployeeFichaProfile::STATUS_ACTIVO,
            'requires_courses' => true,
            'requires_acreditacion' => true,
            'requires_psicofisicos' => true,
        ]);

        return $entry->fresh('profile');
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
            'required_profile' => 'Perfil de prueba política de colas.',
            'service_structure' => 'Turno de prueba política de colas.',
            'cost_center' => 'CC-POL',
            'status' => PersonalRequisition::STATUS_CONTRATADO,
            'status_changed_at' => now(),
        ]);
    }
}
