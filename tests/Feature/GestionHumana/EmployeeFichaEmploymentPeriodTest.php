<?php

namespace Tests\Feature\GestionHumana;

use App\Models\EmployeeFichaEmploymentPeriod;
use App\Models\EmployeeFichaProfile;
use App\Models\EmployeeTerminationFollowup;
use App\Models\PayrollCatalogItem;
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
use App\Rules\Requisitions\HiredDocumentNotDuplicated;
use App\Services\Access\FichaEmpleadosAccessService;
use App\Services\GestionHumana\EmployeeFichaEmploymentPeriodAuditService;
use App\Services\GestionHumana\EmployeeFichaEmploymentPeriodService;
use App\Services\Requisitions\PersonalRequisitionFichaSync;
use App\Support\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\EmployeeFichaMasivosPayload;
use Tests\TestCase;

class EmployeeFichaEmploymentPeriodTest extends TestCase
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

    public function test_ensure_opens_period_for_activo_without_period_and_shows_terminate(): void
    {
        $terminator = User::factory()->create(['must_change_password' => false]);
        $terminator->givePermissionTo(['ficha_empleados.manage', 'ficha_empleados.terminate']);

        $entry = $this->createInFichaEntry(withActivePeriod: false);

        $this->assertDatabaseMissing('employee_ficha_employment_periods', [
            'personal_requisition_ficha_entry_id' => $entry->id,
            'status' => EmployeeFichaEmploymentPeriod::STATUS_ACTIVO,
        ]);

        $this->actingAs($terminator)
            ->get(route('gestion-humana.ficha-empleados.employees.ficha.edit', $entry))
            ->assertOk()
            ->assertSee('Desvinculación', false);

        $this->assertDatabaseHas('employee_ficha_employment_periods', [
            'personal_requisition_ficha_entry_id' => $entry->id,
            'status' => EmployeeFichaEmploymentPeriod::STATUS_ACTIVO,
        ]);
    }

    public function test_backfill_opens_missing_active_periods(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: false);
        $service = app(EmployeeFichaEmploymentPeriodService::class);

        $stats = $service->backfillMissingActivePeriods(null, (int) $entry->moved_to_ficha_by);

        $this->assertSame(1, $stats['opened']);
        $this->assertDatabaseHas('employee_ficha_employment_periods', [
            'personal_requisition_ficha_entry_id' => $entry->id,
            'status' => EmployeeFichaEmploymentPeriod::STATUS_ACTIVO,
        ]);
    }

    public function test_can_terminate_requires_dedicated_permission(): void
    {
        $manager = User::factory()->create(['must_change_password' => false]);
        $manager->givePermissionTo('ficha_empleados.manage');

        $terminator = User::factory()->create(['must_change_password' => false]);
        $terminator->givePermissionTo(['ficha_empleados.manage', 'ficha_empleados.terminate']);

        $access = app(FichaEmpleadosAccessService::class);

        $this->assertFalse($access->canTerminate($manager));
        $this->assertTrue($access->canTerminate($terminator));
    }

    public function test_terminate_closes_active_period_and_marks_profile_desvinculado(): void
    {
        $terminator = User::factory()->create(['must_change_password' => false]);
        $terminator->givePermissionTo(['ficha_empleados.manage', 'ficha_empleados.terminate']);

        $entry = $this->createInFichaEntry(withActivePeriod: true);

        $this->actingAs($terminator)
            ->post(route('gestion-humana.ficha-empleados.employees.ficha.terminate', $entry), [
                'termination_cause_code' => 'RENUNCIA',
                'is_rehireable' => '1',
                'last_work_day' => now()->subDay()->toDateString(),
                'termination_date' => now()->toDateString(),
                'termination_notes' => 'Prueba desvinculacion',
            ])
            ->assertRedirect(route('gestion-humana.ficha-empleados.employees.ficha.edit', $entry));

        $entry->load('profile');

        $this->assertSame(EmployeeFichaProfile::STATUS_DESVINCULADO, $entry->profile->employment_status);
        $this->assertDatabaseMissing('employee_ficha_employment_periods', [
            'personal_requisition_ficha_entry_id' => $entry->id,
            'status' => EmployeeFichaEmploymentPeriod::STATUS_ACTIVO,
        ]);
        $this->assertDatabaseHas('employee_ficha_employment_periods', [
            'personal_requisition_ficha_entry_id' => $entry->id,
            'status' => EmployeeFichaEmploymentPeriod::STATUS_CERRADO,
            'termination_cause_code' => 'RENUNCIA',
            'is_rehireable' => 1,
        ]);
    }

    public function test_manager_without_terminate_permission_cannot_desvincular(): void
    {
        $manager = User::factory()->create(['must_change_password' => false]);
        $manager->givePermissionTo('ficha_empleados.manage');

        $entry = $this->createInFichaEntry(withActivePeriod: true);

        $this->actingAs($manager)
            ->post(route('gestion-humana.ficha-empleados.employees.ficha.terminate', $entry), [
                'termination_cause_code' => 'RENUNCIA',
                'is_rehireable' => '1',
                'last_work_day' => now()->subDay()->toDateString(),
                'termination_date' => now()->toDateString(),
            ])
            ->assertForbidden();
    }

    public function test_rehire_sync_puts_recontratable_employee_back_to_pending(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: true);

        $periodService = app(EmployeeFichaEmploymentPeriodService::class);
        $periodService->closeActivePeriod($entry, [
            'termination_cause_code' => 'FIN_CONTRATO',
            'is_rehireable' => true,
            'last_work_day' => now()->subDays(2)->toDateString(),
            'termination_date' => now()->subDay()->toDateString(),
        ], User::factory()->create()->id);
        $periodService->syncProfileAfterTermination($entry);

        $newRequisition = $this->createRequisition('REQ-REHIRE-001', [
            'hired_document' => $entry->hired_document,
            'hired_full_name' => $entry->hired_full_name,
        ]);

        app(PersonalRequisitionFichaSync::class)->syncOnUpdate(
            $newRequisition,
            PersonalRequisition::STATUS_CONTRATADO,
            $entry->hired_document,
            $entry->hired_full_name,
            false,
            User::factory()->create()->id,
        );

        $entry->refresh();

        $this->assertNull($entry->moved_to_ficha_at);
        $this->assertTrue($entry->isRehirePending());
        $this->assertSame($newRequisition->id, $entry->personal_requisition_id);
    }

    public function test_non_rehireable_employee_blocks_duplicate_document_on_requisition(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: true);

        $periodService = app(EmployeeFichaEmploymentPeriodService::class);
        $periodService->closeActivePeriod($entry, [
            'termination_cause_code' => 'DESPIDO',
            'is_rehireable' => false,
            'last_work_day' => now()->subDays(2)->toDateString(),
            'termination_date' => now()->subDay()->toDateString(),
        ], User::factory()->create()->id);
        $periodService->syncProfileAfterTermination($entry);

        $this->createRequisition('REQ-REHIRE-BLOCK', [
            'hired_document' => $entry->hired_document,
            'hired_full_name' => $entry->hired_full_name,
        ]);

        $validator = validator(
            ['hired_document' => $entry->hired_document],
            ['hired_document' => [new HiredDocumentNotDuplicated(999, false, null)]],
        );

        $this->assertTrue($validator->fails());
        $this->assertStringContainsString(HiredDocumentNotDuplicated::PREFIX_REHIRE_NOT_ALLOWED, $validator->errors()->first('hired_document'));
    }

    public function test_explicit_not_rehireable_cannot_be_confirmed(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: true);

        $periodService = app(EmployeeFichaEmploymentPeriodService::class);
        $closed = $periodService->closeActivePeriod($entry, [
            'termination_cause_code' => 'DESPIDO',
            'is_rehireable' => false,
            'last_work_day' => now()->subDays(2)->toDateString(),
            'termination_date' => now()->subDay()->toDateString(),
        ], User::factory()->create()->id);
        $periodService->syncProfileAfterTermination($entry);

        EmployeeTerminationFollowup::factory()->forPeriod($closed)->create([
            'document_number' => $entry->hired_document,
            'full_name' => $entry->hired_full_name,
        ]);

        $validator = validator(
            ['hired_document' => $entry->hired_document],
            ['hired_document' => [new HiredDocumentNotDuplicated(999, true, $entry->hired_document)]],
        );

        $this->assertTrue($validator->fails());
        $this->assertStringContainsString(HiredDocumentNotDuplicated::PREFIX_REHIRE_NOT_ALLOWED, $validator->errors()->first('hired_document'));
    }

    public function test_untracked_desvinculado_requires_confirmation_on_requisition(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: true);

        $periodService = app(EmployeeFichaEmploymentPeriodService::class);
        $periodService->closeActivePeriod($entry, [
            'termination_cause_code' => 'FIN_CONTRATO',
            'is_rehireable' => null,
            'last_work_day' => now()->subDays(2)->toDateString(),
            'termination_date' => now()->subDay()->toDateString(),
        ], User::factory()->create()->id);
        $periodService->syncProfileAfterTermination($entry);

        $this->assertFalse(EmployeeTerminationFollowup::query()
            ->where('personal_requisition_ficha_entry_id', $entry->id)
            ->exists());

        $validator = validator(
            ['hired_document' => $entry->hired_document],
            ['hired_document' => [new HiredDocumentNotDuplicated(999, false, null)]],
        );

        $this->assertTrue($validator->fails());
        $this->assertStringContainsString(HiredDocumentNotDuplicated::PREFIX_REHIRE_UNTRACKED, $validator->errors()->first('hired_document'));
    }

    public function test_untracked_desvinculado_confirmed_sync_puts_employee_back_to_pending(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: true);

        $periodService = app(EmployeeFichaEmploymentPeriodService::class);
        $periodService->closeActivePeriod($entry, [
            'termination_cause_code' => 'FIN_CONTRATO',
            'is_rehireable' => null,
            'last_work_day' => now()->subDays(2)->toDateString(),
            'termination_date' => now()->subDay()->toDateString(),
        ], User::factory()->create()->id);
        $periodService->syncProfileAfterTermination($entry);

        $validator = validator(
            ['hired_document' => $entry->hired_document],
            ['hired_document' => [new HiredDocumentNotDuplicated(999, true, $entry->hired_document)]],
        );

        $this->assertFalse($validator->fails());

        $newRequisition = $this->createRequisition('REQ-REHIRE-UNTRACKED', [
            'hired_document' => $entry->hired_document,
            'hired_full_name' => $entry->hired_full_name,
        ]);

        app(PersonalRequisitionFichaSync::class)->syncOnUpdate(
            $newRequisition,
            PersonalRequisition::STATUS_CONTRATADO,
            $entry->hired_document,
            $entry->hired_full_name,
            true,
            User::factory()->create()->id,
        );

        $entry->refresh();

        $this->assertNull($entry->moved_to_ficha_at);
        $this->assertTrue($entry->isRehirePending());
        $this->assertSame($newRequisition->id, $entry->personal_requisition_id);
    }

    public function test_desvinculado_without_period_or_followup_confirmed_allows_rehire(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: false);
        $entry->profile->update([
            'employment_status' => EmployeeFichaProfile::STATUS_DESVINCULADO,
            'termination_date' => now()->subDay()->toDateString(),
        ]);

        $this->assertFalse(EmployeeTerminationFollowup::query()
            ->where('personal_requisition_ficha_entry_id', $entry->id)
            ->exists());

        $blocked = validator(
            ['hired_document' => $entry->hired_document],
            ['hired_document' => [new HiredDocumentNotDuplicated(999, false, null)]],
        );

        $this->assertTrue($blocked->fails());
        $this->assertStringContainsString(HiredDocumentNotDuplicated::PREFIX_REHIRE_UNTRACKED, $blocked->errors()->first('hired_document'));

        $confirmed = validator(
            ['hired_document' => $entry->hired_document],
            ['hired_document' => [new HiredDocumentNotDuplicated(999, true, $entry->hired_document)]],
        );

        $this->assertFalse($confirmed->fails());

        $newRequisition = $this->createRequisition('REQ-REHIRE-NO-PERIOD', [
            'hired_document' => $entry->hired_document,
            'hired_full_name' => $entry->hired_full_name,
        ]);

        app(PersonalRequisitionFichaSync::class)->syncOnUpdate(
            $newRequisition,
            PersonalRequisition::STATUS_CONTRATADO,
            $entry->hired_document,
            $entry->hired_full_name,
            true,
            User::factory()->create()->id,
        );

        $entry->refresh();

        $this->assertNull($entry->moved_to_ficha_at);
        $this->assertSame($newRequisition->id, $entry->personal_requisition_id);
    }

    public function test_rehireable_with_followup_allows_hired_document_without_confirmation(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: true);

        $periodService = app(EmployeeFichaEmploymentPeriodService::class);
        $closed = $periodService->closeActivePeriod($entry, [
            'termination_cause_code' => 'FIN_CONTRATO',
            'is_rehireable' => true,
            'last_work_day' => now()->subDays(2)->toDateString(),
            'termination_date' => now()->subDay()->toDateString(),
        ], User::factory()->create()->id);
        $periodService->syncProfileAfterTermination($entry);

        EmployeeTerminationFollowup::factory()->forPeriod($closed)->create([
            'document_number' => $entry->hired_document,
            'full_name' => $entry->hired_full_name,
        ]);

        $validator = validator(
            ['hired_document' => $entry->hired_document],
            ['hired_document' => [new HiredDocumentNotDuplicated(999, false, null)]],
        );

        $this->assertFalse($validator->fails());
    }

    public function test_saving_ficha_of_desvinculado_does_not_open_a_new_period(): void
    {
        $manager = User::factory()->create(['must_change_password' => false]);
        $manager->givePermissionTo(['ficha_empleados.manage', 'ficha_empleados.terminate']);

        $entry = $this->createInFichaEntry(withActivePeriod: true);
        $service = app(EmployeeFichaEmploymentPeriodService::class);

        $service->closeActivePeriod($entry, [
            'termination_cause_code' => 'RENUNCIA',
            'is_rehireable' => true,
            'last_work_day' => now()->subDays(2)->toDateString(),
            'termination_date' => now()->subDay()->toDateString(),
        ], $manager->id);
        $service->syncProfileAfterTermination($entry);

        $entry->refresh()->load('profile');

        $this->actingAs($manager)
            ->patch(route('gestion-humana.ficha-empleados.employees.ficha.update', $entry), $this->masivosCorePayload([
                'hire_date' => $entry->profile->hire_date->toDateString(),
            ]))
            ->assertRedirect(route('gestion-humana.ficha-empleados.employees.ficha.edit', $entry));

        $this->assertDatabaseMissing('employee_ficha_employment_periods', [
            'personal_requisition_ficha_entry_id' => $entry->id,
            'status' => EmployeeFichaEmploymentPeriod::STATUS_ACTIVO,
        ]);

        $this->assertSame(1, EmployeeFichaEmploymentPeriod::query()
            ->where('personal_requisition_ficha_entry_id', $entry->id)
            ->count());

        $this->assertSame(
            EmployeeFichaProfile::STATUS_DESVINCULADO,
            $entry->fresh()->profile->employment_status,
        );
    }

    public function test_same_requisition_and_hire_date_reuses_period_instead_of_creating(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: false);
        $service = app(EmployeeFichaEmploymentPeriodService::class);
        $hireDate = now()->subMonth()->toDateString();

        $first = $service->openPeriod($entry, [
            'hire_date' => $hireDate,
            'position_name' => 'GUARDA',
            'position_code' => 'GUARDA',
        ], 1, $entry->personal_requisition_id);

        // Misma requisición + misma fecha de ingreso: no debe crear un segundo vínculo
        // (se cierra el anterior sin seguimiento para simular el historial legado).
        $first->forceFill([
            'status' => EmployeeFichaEmploymentPeriod::STATUS_CERRADO,
            'termination_date' => $hireDate,
            'last_work_day' => $hireDate,
        ])->save();

        $second = $service->openPeriod($entry->fresh(), [
            'hire_date' => $hireDate,
            'position_name' => 'GUARDA DE SEGURIDAD',
            'position_code' => 'GUARDA_SEG',
        ], 1, $entry->personal_requisition_id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, EmployeeFichaEmploymentPeriod::query()
            ->where('personal_requisition_ficha_entry_id', $entry->id)
            ->count());
        $this->assertSame('GUARDA DE SEGURIDAD', $second->fresh()->position_name);
    }

    public function test_new_period_requires_hire_date_after_previous_termination(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: true);
        $service = app(EmployeeFichaEmploymentPeriodService::class);

        $service->closeActivePeriod($entry, [
            'termination_cause_code' => 'RENUNCIA',
            'is_rehireable' => true,
            'last_work_day' => now()->subDay()->toDateString(),
            'termination_date' => now()->toDateString(),
        ], 1);

        $this->expectException(ValidationException::class);

        $service->openPeriod($entry->fresh(), [
            'hire_date' => now()->subDay()->toDateString(),
        ], 1, $this->createRequisition('REQ-REHIRE-EARLY-'.uniqid())->id);
    }

    public function test_new_period_opens_when_hire_date_is_after_termination(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: true);
        $service = app(EmployeeFichaEmploymentPeriodService::class);

        $service->closeActivePeriod($entry, [
            'termination_cause_code' => 'RENUNCIA',
            'is_rehireable' => true,
            'last_work_day' => now()->subDays(2)->toDateString(),
            'termination_date' => now()->subDay()->toDateString(),
        ], 1);

        $period = $service->openPeriod($entry->fresh(), [
            'hire_date' => now()->toDateString(),
        ], 1, $this->createRequisition('REQ-REHIRE-OK-'.uniqid())->id);

        $this->assertSame(2, (int) $period->sequence);
        $this->assertTrue($period->isActive());
    }

    public function test_audit_service_reports_ghost_active_period_and_fix_removes_it(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: true);
        $service = app(EmployeeFichaEmploymentPeriodService::class);

        $closed = $service->closeActivePeriod($entry, [
            'termination_cause_code' => 'RENUNCIA',
            'is_rehireable' => true,
            'last_work_day' => now()->subDays(2)->toDateString(),
            'termination_date' => now()->subDay()->toDateString(),
        ], 1);
        $service->syncProfileAfterTermination($entry);

        // Simula el defecto histórico: vínculo activo duplicado sobre un desvinculado.
        $ghost = EmployeeFichaEmploymentPeriod::query()->create([
            'personal_requisition_ficha_entry_id' => $entry->id,
            'personal_requisition_id' => $entry->personal_requisition_id,
            'sequence' => 2,
            'status' => EmployeeFichaEmploymentPeriod::STATUS_ACTIVO,
            'hire_date' => $closed->hire_date,
            'position_name' => 'GUARDA DE SEGURIDAD',
            'opened_by' => 1,
        ]);

        $audit = app(EmployeeFichaEmploymentPeriodAuditService::class);
        $issues = $audit->findIssues();

        $this->assertNotEmpty($issues['active_with_desvinculado_profile']);
        $this->assertNotEmpty($issues['duplicate_linkage']);

        $result = $audit->fixGhostActivePeriods(dryRun: false);

        $this->assertContains($ghost->id, $result['removed']);
        $this->assertDatabaseMissing('employee_ficha_employment_periods', ['id' => $ghost->id]);
        $this->assertDatabaseHas('employee_ficha_employment_periods', [
            'id' => $closed->id,
            'status' => EmployeeFichaEmploymentPeriod::STATUS_CERRADO,
        ]);
    }

    public function test_audit_fix_closes_single_active_period_of_desvinculado_instead_of_deleting(): void
    {
        $entry = $this->createInFichaEntry(withActivePeriod: true);
        $service = app(EmployeeFichaEmploymentPeriodService::class);

        // Legado: perfil desvinculado con el único vínculo aún activo y sin seguimiento.
        $active = $service->activePeriod($entry);
        $entry->profile->forceFill([
            'employment_status' => EmployeeFichaProfile::STATUS_DESVINCULADO,
            'termination_date' => now()->subDay()->toDateString(),
        ])->save();

        $audit = app(EmployeeFichaEmploymentPeriodAuditService::class);
        $result = $audit->fixGhostActivePeriods(dryRun: false);

        $this->assertContains($active->id, $result['closed']);
        $this->assertDatabaseHas('employee_ficha_employment_periods', [
            'id' => $active->id,
            'status' => EmployeeFichaEmploymentPeriod::STATUS_CERRADO,
        ]);
    }

    private function createInFichaEntry(bool $withActivePeriod = false): PersonalRequisitionFichaEntry
    {
        $requisition = $this->createRequisition('REQ-PERIOD-'.uniqid());
        $mover = User::factory()->create(['must_change_password' => false]);

        $entry = PersonalRequisitionFichaEntry::query()->create([
            'personal_requisition_id' => $requisition->id,
            'hired_document' => '10'.random_int(10000000, 99999999),
            'hired_full_name' => 'Empleado Periodo Test',
            'moved_to_ficha_at' => now(),
            'moved_to_ficha_by' => $mover->id,
            'created_by' => $mover->id,
        ]);

        EmployeeFichaProfile::query()->create([
            'personal_requisition_ficha_entry_id' => $entry->id,
            'document_number' => $entry->hired_document,
            'full_name' => $entry->hired_full_name,
            'employment_status' => EmployeeFichaProfile::STATUS_ACTIVO,
            'hire_date' => now()->subMonth()->toDateString(),
            'position_name' => 'Vigilante',
        ]);

        if ($withActivePeriod) {
            EmployeeFichaEmploymentPeriod::query()->create([
                'personal_requisition_ficha_entry_id' => $entry->id,
                'personal_requisition_id' => $requisition->id,
                'sequence' => 1,
                'status' => EmployeeFichaEmploymentPeriod::STATUS_ACTIVO,
                'hire_date' => now()->subMonth()->toDateString(),
                'position_name' => 'Vigilante',
                'opened_by' => $mover->id,
            ]);
        }

        PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'termination_cause', 'code' => 'RENUNCIA'],
            ['name' => 'Renuncia voluntaria', 'sort_order' => 1, 'is_active' => true],
        );

        PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'termination_cause', 'code' => 'FIN_CONTRATO'],
            ['name' => 'Fin de contrato', 'sort_order' => 2, 'is_active' => true],
        );

        PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'termination_cause', 'code' => 'DESPIDO'],
            ['name' => 'Despido', 'sort_order' => 3, 'is_active' => true],
        );

        return $entry->fresh(['profile']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createRequisition(string $code, array $overrides = []): PersonalRequisition
    {
        $requester = User::factory()->create(['must_change_password' => false]);

        return PersonalRequisition::query()->create(array_merge([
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
            'required_profile' => 'Perfil de prueba.',
            'service_structure' => 'Turno de prueba.',
            'cost_center' => 'CC-FICHA',
            'status' => PersonalRequisition::STATUS_CONTRATADO,
            'status_changed_at' => now(),
        ], $overrides));
    }
}
