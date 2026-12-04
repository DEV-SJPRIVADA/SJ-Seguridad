<?php

namespace Tests\Feature\GestionHumana;

use App\Exports\BaseExport;
use App\Models\AcreditacionAcreditado;
use App\Models\AcreditacionReporteDiarioCarga;
use App\Models\AcreditacionReporteDiarioFila;
use App\Models\EmployeeFichaProfile;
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
use App\Services\Access\AcreditacionesAccessService;
use App\Services\GestionHumana\AcreditacionCargoMatchNormalizer;
use App\Services\GestionHumana\AcreditacionValidacionesExportService;
use App\Services\GestionHumana\AcreditacionValidacionesResultStore;
use App\Support\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AcreditacionesValidacionesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        PermissionCatalog::sync();
        Cache::flush();
    }

    public function test_viewer_cannot_see_validaciones_tab_and_gets_forbidden(): void
    {
        $viewer = $this->viewerUser();
        $service = app(AcreditacionesAccessService::class);

        $this->assertNotContains('validaciones', $service->visibleTabsFor($viewer));

        $this->actingAs($viewer)
            ->get(route('gestion-humana.acreditaciones.validaciones'))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->get(route('gestion-humana.acreditaciones.acreditados'))
            ->assertOk()
            ->assertDontSee('Validaciones', false);
    }

    public function test_editor_sees_validaciones_tab_and_shell(): void
    {
        $editor = $this->editorUser();
        $service = app(AcreditacionesAccessService::class);
        $today = Carbon::now(config('app.timezone'))->toDateString();

        $this->assertContains('validaciones', $service->visibleTabsFor($editor));

        $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones'))
            ->assertOk()
            ->assertSee('Validaciones', false)
            ->assertSee('validaciones_fecha_reporte', false)
            ->assertSee($today, false)
            ->assertSee('Ejecutar validaciones', false)
            ->assertSee('editActionUrl()', false)
            ->assertSee("return this.editForm.update_url || ''", false);
    }

    public function test_day_without_carga_shows_gate_message_and_reporte_link(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-20';

        $response = $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
            ]));

        $response->assertOk()
            ->assertSee('No hay carga de Reporte Diario para esta fecha', false)
            ->assertSee(
                route('gestion-humana.acreditaciones.reporte-diario', ['fecha_reporte' => $fecha], false),
                false,
            )
            ->assertDontSee('Gate OK', false);
    }

    public function test_day_with_only_one_origen_shows_missing_origen_message(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-21';

        AcreditacionReporteDiarioCarga::factory()
            ->withProceso($editor->id, 3)
            ->create(['fecha_reporte' => $fecha]);

        $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
            ]))
            ->assertOk()
            ->assertSee('Falta carga Acreditado APO', false)
            ->assertDontSee('Gate OK', false);

        AcreditacionReporteDiarioCarga::query()->whereDate('fecha_reporte', $fecha)->delete();

        AcreditacionReporteDiarioCarga::factory()
            ->withAcreditado($editor->id, 2)
            ->create(['fecha_reporte' => $fecha]);

        $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
            ]))
            ->assertOk()
            ->assertSee('Falta carga En proceso', false)
            ->assertDontSee('Gate OK', false);
    }

    public function test_day_with_both_origins_shows_gate_ok(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-22';

        AcreditacionReporteDiarioCarga::factory()
            ->withProceso($editor->id, 5)
            ->withAcreditado($editor->id, 4)
            ->create(['fecha_reporte' => $fecha]);

        $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
            ]))
            ->assertOk()
            ->assertSee('Gate OK', false)
            ->assertSee('Listo para validar', false)
            ->assertSee('Pulse Ejecutar validaciones', false);
    }

    public function test_future_fecha_reporte_is_clamped_to_today(): void
    {
        $editor = $this->editorUser();
        $today = Carbon::now(config('app.timezone'))->toDateString();
        $future = Carbon::now(config('app.timezone'))->addDays(3)->toDateString();

        $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $future,
            ]))
            ->assertOk()
            ->assertSee('value="'.$today.'"', false);
    }

    public function test_viewer_forbidden_on_post_ejecutar(): void
    {
        $viewer = $this->viewerUser();
        $fecha = '2026-09-22';

        AcreditacionReporteDiarioCarga::factory()
            ->withProceso($viewer->id, 1)
            ->withAcreditado($viewer->id, 1)
            ->create(['fecha_reporte' => $fecha]);

        $this->actingAs($viewer)
            ->post(route('gestion-humana.acreditaciones.validaciones.run'), [
                'fecha_reporte' => $fecha,
            ])
            ->assertForbidden();
    }

    public function test_gate_fail_does_not_execute(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-18';

        AcreditacionReporteDiarioCarga::factory()
            ->withProceso($editor->id, 2)
            ->create(['fecha_reporte' => $fecha]);

        $this->actingAs($editor)
            ->post(route('gestion-humana.acreditaciones.validaciones.run'), [
                'fecha_reporte' => $fecha,
            ])
            ->assertRedirect(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
            ]))
            ->assertSessionHas('error');

        $this->assertNull(
            Cache::get(app(AcreditacionValidacionesResultStore::class)->cacheKey(
                $editor->id,
                $fecha,
                'any',
            )),
        );
    }

    public function test_both_origins_execute_returns_token_and_counts(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-17';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        $response = $this->actingAs($editor)
            ->post(route('gestion-humana.acreditaciones.validaciones.run'), [
                'fecha_reporte' => $fecha,
            ]);

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertNotNull($location);
        $this->assertStringContainsString('run_token=', $location);
        $this->assertStringContainsString('fecha_reporte='.$fecha, $location);

        parse_str(parse_url($location, PHP_URL_QUERY) ?: '', $query);
        $token = (string) ($query['run_token'] ?? '');
        $this->assertNotSame('', $token);

        $payload = app(AcreditacionValidacionesResultStore::class)->get($editor->id, $fecha, $token);
        $this->assertNotNull($payload);
        $this->assertArrayHasKey('counts', $payload);
        foreach (AcreditacionValidacionesResultStore::COLAS as $cola) {
            $this->assertArrayHasKey($cola, $payload['counts']);
        }
    }

    public function test_cola_sin_acreditacion_includes_activo_without_acreditado(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-16';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        $this->createFicha('111111', 'Sin Acred', EmployeeFichaProfile::STATUS_ACTIVO, [
            'position_name' => 'Vigilante Ficha',
        ]);
        $this->createFicha('222222', 'Con Acred', EmployeeFichaProfile::STATUS_ACTIVO);
        $this->createFicha('333333', 'Inactivo', EmployeeFichaProfile::STATUS_DESVINCULADO);

        AcreditacionAcreditado::factory()->create([
            'document_number' => '222222',
            'full_name' => 'Con Acred',
            'cargo_apo' => 'VIGILANTE',
        ]);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $rows = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION]);
        $docs = $rows->pluck('document_number')->all();

        $this->assertContains('111111', $docs);
        $this->assertNotContains('222222', $docs);
        $this->assertNotContains('333333', $docs);

        $sin = $rows->firstWhere('document_number', '111111');
        $this->assertNotNull($sin);
        $this->assertSame('Vigilante Ficha', $sin['cargo'] ?? null);
    }

    public function test_cola_sin_acreditacion_does_not_skip_low_id_when_chunking(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-16';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        // Target created first (low id) with a document_number that sorts after filler docs.
        $this->createFicha('1151963257', 'Target No Skip', EmployeeFichaProfile::STATUS_ACTIVO);

        $now = now();
        $filler = [];
        for ($i = 1; $i <= 500; $i++) {
            $filler[] = [
                'document_number' => sprintf('0000%04d', $i),
                'full_name' => 'Filler '.$i,
                'employment_status' => EmployeeFichaProfile::STATUS_ACTIVO,
                'requires_acreditacion' => true,
                'requires_courses' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        EmployeeFichaProfile::query()->insert($filler);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $docs = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION])
            ->pluck('document_number')
            ->all();

        $this->assertContains('1151963257', $docs);
    }

    public function test_cola_sin_acreditacion_resolves_personal_tipo_from_requisition_area(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-05';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        $this->createFichaWithRequisitionArea('777001', 'Operativo Uno', 'operaciones', 'Escolta');
        $this->createFichaWithRequisitionArea('777002', 'Admin Uno', 'gestion_humana', 'Analista');

        $payload = $this->runAndGetPayload($editor, $fecha);
        $rows = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION])
            ->keyBy('document_number');

        $this->assertSame('OPERATIVO', $rows['777001']['personal_tipo'] ?? null);
        $this->assertSame('Escolta', $rows['777001']['cargo'] ?? null);
        $this->assertSame('ADMINISTRATIVO', $rows['777002']['personal_tipo'] ?? null);
        $this->assertSame('Analista', $rows['777002']['cargo'] ?? null);
    }

    public function test_datatable_filters_sin_acreditacion_by_cargo_and_personal_tipo(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-04';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'position', 'code' => 'VIG-AV'],
            ['name' => 'Vigilante', 'is_active' => true, 'sort_order' => 1],
        );
        PayrollCatalogItem::query()->firstOrCreate(
            ['catalog_type' => 'position', 'code' => 'AUX-AV'],
            ['name' => 'Auxiliar', 'is_active' => true, 'sort_order' => 2],
        );

        $this->createFichaWithRequisitionArea('888001', 'Filtro Oper', 'operaciones', 'Vigilante');
        $this->createFichaWithRequisitionArea('888002', 'Filtro Admin', 'gestion_humana', 'Auxiliar');

        $payload = $this->runAndGetPayload($editor, $fecha);
        $token = $payload['run_token'];

        $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
            ]))
            ->assertOk()
            ->assertSee('filter_sin_acreditacion_cargo', false)
            ->assertSee('Vigilante', false)
            ->assertSee('Auxiliar', false);

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'draw' => 1,
                'start' => 0,
                'length' => 25,
                'personal_tipo' => 'OPERATIVO',
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.document_number', '888001')
            ->assertJsonPath('data.0.cargo', 'Vigilante')
            ->assertJsonPath('data.0.personal_tipo', 'OPERATIVO');

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'draw' => 2,
                'start' => 0,
                'length' => 25,
                'cargo' => 'Auxiliar',
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.document_number', '888002');
    }

    public function test_sin_acreditacion_datatable_has_document_row_checkboxes_and_bulk_selectable(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-02';
        $this->seedBothOriginsCarga($editor->id, $fecha);
        $this->createFichaWithRequisitionArea('777101', 'Select Doc A', 'operaciones', 'Vigilante');
        $this->createFichaWithRequisitionArea('777102', 'Select Doc B', 'gestion_humana', 'Auxiliar');

        $payload = $this->runAndGetPayload($editor, $fecha);
        $token = $payload['run_token'];

        $data = $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'draw' => 1,
                'start' => 0,
                'length' => 50,
                'document_number' => '777101',
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->json('data');

        $this->assertNotEmpty($data);
        $this->assertStringContainsString('js-validaciones-row-select-doc', (string) ($data[0]['select'] ?? ''));
        $this->assertStringContainsString('777101', (string) ($data[0]['select'] ?? ''));
        $this->assertStringNotContainsString('js-validaciones-row-select"', (string) ($data[0]['select'] ?? ''));

        $bulk = $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.bulk-selectable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'document_number' => '7771',
            ]))
            ->assertOk()
            ->json('data');

        $docs = collect($bulk)->pluck('document_number')->all();
        $this->assertContains('777101', $docs);
        $this->assertContains('777102', $docs);
        $this->assertTrue(collect($bulk)->every(
            fn (array $row): bool => ($row['select_kind'] ?? '') === 'document' && empty($row['id'])
        ));
    }

    public function test_cola_ausente_reporte_when_pair_missing_from_any_origen(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-15';
        $carga = $this->seedBothOriginsCarga($editor->id, $fecha);

        AcreditacionReporteDiarioFila::factory()->proceso()->create([
            'carga_id' => $carga->id,
            'document_number' => '444444',
            'cargo' => 'VIGILANTE',
        ]);

        $this->createFicha('555555', 'Ausente Par', EmployeeFichaProfile::STATUS_ACTIVO, [
            'position_name' => 'Cargo Desde Ficha',
        ]);

        $ausente = AcreditacionAcreditado::factory()->create([
            'document_number' => '555555',
            'full_name' => 'Ausente Par',
            'cargo' => 'TEXTO VIEJO ACREDITADO',
            'cargo_apo' => 'VIGILANTE',
            'estado' => AcreditacionAcreditado::ESTADO_ACREDITADO,
        ]);

        $presente = AcreditacionAcreditado::factory()->create([
            'document_number' => '444444',
            'full_name' => 'Presente Par',
            'cargo_apo' => 'VIGILANTE',
            'estado' => AcreditacionAcreditado::ESTADO_ACREDITADO,
        ]);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $rows = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_AUSENTE_REPORTE]);
        $ids = $rows->pluck('acreditado_id')->all();

        $this->assertContains($ausente->id, $ids);
        $this->assertNotContains($presente->id, $ids);

        $ausenteRow = $rows->firstWhere('acreditado_id', $ausente->id);
        $this->assertNotNull($ausenteRow);
        $this->assertSame('Cargo Desde Ficha', $ausenteRow['cargo'] ?? null);
    }

    public function test_cola_en_proceso_ya_acreditado_only_when_pair_in_origen_acreditado(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-14';
        $carga = $this->seedBothOriginsCarga($editor->id, $fecha);

        AcreditacionReporteDiarioFila::factory()->acreditado()->create([
            'carga_id' => $carga->id,
            'document_number' => '666666',
            'cargo' => 'ESCOLTA',
            'vigencia_acr' => '2027-06-01',
        ]);

        AcreditacionReporteDiarioFila::factory()->proceso()->create([
            'carga_id' => $carga->id,
            'document_number' => '777777',
            'cargo' => 'ESCOLTA',
        ]);

        $this->createFicha('666666', 'Ya Acreditado APO', EmployeeFichaProfile::STATUS_ACTIVO);
        $this->createFicha('777777', 'Solo Proceso', EmployeeFichaProfile::STATUS_ACTIVO);

        $match = AcreditacionAcreditado::factory()->enProceso()->create([
            'document_number' => '666666',
            'full_name' => 'Ya Acreditado APO',
            'cargo_apo' => 'ESCOLTA',
        ]);

        $onlyProceso = AcreditacionAcreditado::factory()->enProceso()->create([
            'document_number' => '777777',
            'full_name' => 'Solo Proceso',
            'cargo_apo' => 'ESCOLTA',
        ]);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $rows = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_EN_PROCESO_YA_ACREDITADO]);
        $ids = $rows->pluck('acreditado_id')->all();

        $this->assertContains($match->id, $ids);
        $this->assertNotContains($onlyProceso->id, $ids);

        $matchRow = $rows->firstWhere('acreditado_id', $match->id);
        $this->assertNotNull($matchRow);
        $this->assertSame('2027-06-01', $matchRow['vigencia_apo'] ?? null);
    }

    public function test_datatable_and_bulk_selectable_filter_en_proceso_by_vigencia_apo(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-03';
        $carga = $this->seedBothOriginsCarga($editor->id, $fecha);

        AcreditacionReporteDiarioFila::factory()->acreditado()->create([
            'carga_id' => $carga->id,
            'document_number' => '661001',
            'cargo' => 'ESCOLTA',
            'vigencia_acr' => '2027-06-01',
        ]);
        AcreditacionReporteDiarioFila::factory()->acreditado()->create([
            'carga_id' => $carga->id,
            'document_number' => '661002',
            'cargo' => 'ESCOLTA',
            'vigencia_acr' => '2027-07-15',
        ]);

        $this->createFicha('661001', 'Vigencia Apo A', EmployeeFichaProfile::STATUS_ACTIVO);
        $this->createFicha('661002', 'Vigencia Apo B', EmployeeFichaProfile::STATUS_ACTIVO);

        $matchA = AcreditacionAcreditado::factory()->enProceso()->create([
            'document_number' => '661001',
            'full_name' => 'Vigencia Apo A',
            'cargo_apo' => 'ESCOLTA',
        ]);
        $matchB = AcreditacionAcreditado::factory()->enProceso()->create([
            'document_number' => '661002',
            'full_name' => 'Vigencia Apo B',
            'cargo_apo' => 'ESCOLTA',
        ]);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $token = $payload['run_token'];

        $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
            ]))
            ->assertOk()
            ->assertSee('filter_en_proceso_ya_acreditado_vigencia_apo', false)
            ->assertSee('Seleccionar todos los del filtro actual', false);

        $dt = $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_EN_PROCESO_YA_ACREDITADO,
                'draw' => 1,
                'start' => 0,
                'length' => 25,
                'vigencia_apo' => '2027-06-01',
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->json('data');

        $this->assertCount(1, $dt);
        $this->assertStringContainsString('661001', html_entity_decode((string) ($dt[0]['document_number'] ?? '')));
        $this->assertStringContainsString('js-validaciones-row-select', (string) ($dt[0]['select'] ?? ''));

        $bulk = $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.bulk-selectable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_EN_PROCESO_YA_ACREDITADO,
                'vigencia_apo' => '2027-06-01',
            ]))
            ->assertOk()
            ->json('data');

        $bulkIds = collect($bulk)->pluck('id')->all();
        $this->assertContains($matchA->id, $bulkIds);
        $this->assertNotContains($matchB->id, $bulkIds);
    }

    public function test_colas_en_proceso_y_vencidas_muestran_cargo_ficha_y_lo_filtran(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-07';
        $carga = $this->seedBothOriginsCarga($editor->id, $fecha);

        // EN PROCESO ya acreditado: dos fichas con cargos distintos.
        foreach ([['662001', 'Supervisor Ficha'], ['662002', 'Analista Ficha']] as [$doc, $cargoFicha]) {
            AcreditacionReporteDiarioFila::factory()->acreditado()->create([
                'carga_id' => $carga->id,
                'document_number' => $doc,
                'cargo' => 'ESCOLTA',
                'vigencia_acr' => '2027-06-01',
            ]);
            $this->createFicha($doc, 'En Proceso '.$doc, EmployeeFichaProfile::STATUS_ACTIVO, [
                'position_name' => $cargoFicha,
            ]);
            AcreditacionAcreditado::factory()->enProceso()->create([
                'document_number' => $doc,
                'full_name' => 'En Proceso '.$doc,
                'cargo_apo' => 'ESCOLTA',
            ]);
        }

        // Vencidas: un desacreditado con cargo de ficha propio.
        $this->createFicha('663001', 'Vencida Cargo', EmployeeFichaProfile::STATUS_ACTIVO, [
            'position_name' => 'Coordinador Ficha',
        ]);
        AcreditacionAcreditado::factory()->desacreditado()->create([
            'document_number' => '663001',
            'full_name' => 'Vencida Cargo',
            'cargo_apo' => 'VIGILANTE',
        ]);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $token = $payload['run_token'];

        // La vista expone el filtro Cargo Ficha en ambas colas.
        $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
            ]))
            ->assertOk()
            ->assertSee('filter_en_proceso_ya_acreditado_cargo', false)
            ->assertSee('filter_vencidas_cargo', false)
            ->assertSee('Cargo Ficha', false);

        // Tabla EN PROCESO: columna Cargo Ficha, filtrable y ordenable.
        $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_EN_PROCESO_YA_ACREDITADO,
                'draw' => 1,
                'start' => 0,
                'length' => 25,
                'cargo' => 'Supervisor Ficha',
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.cargo', 'Supervisor Ficha')
            ->assertJsonPath('data.0.cargo_apo', 'ESCOLTA');

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_EN_PROCESO_YA_ACREDITADO,
                'draw' => 2,
                'start' => 0,
                'length' => 25,
                'order' => [['column' => 3, 'dir' => 'asc']],
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.cargo', 'Analista Ficha');

        // Tabla VENCIDAS: cargo de ficha visible.
        $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_VENCIDAS,
                'draw' => 3,
                'start' => 0,
                'length' => 25,
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.cargo', 'Coordinador Ficha');

        // Export de las dos colas: encabezado y valor de Cargo Ficha.
        foreach ([
            AcreditacionValidacionesResultStore::COLA_EN_PROCESO_YA_ACREDITADO => 'Supervisor Ficha',
            AcreditacionValidacionesResultStore::COLA_VENCIDAS => 'Coordinador Ficha',
        ] as $cola => $cargoEsperado) {
            $response = $this->actingAs($editor)
                ->get(route('gestion-humana.acreditaciones.validaciones.export', [
                    'fecha_reporte' => $fecha,
                    'run_token' => $token,
                    'cola' => $cola,
                ]));

            $response->assertOk();

            $temp = tempnam(sys_get_temp_dir(), 'valcargo');
            $this->assertNotFalse($temp);
            file_put_contents($temp, $response->streamedContent());

            try {
                $sheet = IOFactory::load($temp)->getActiveSheet();
                $values = [];
                foreach ($sheet->toArray(null, true, true, true) as $row) {
                    $values[] = implode('|', array_map(static fn ($v): string => trim((string) $v), $row));
                }
                $joined = implode("\n", $values);
                $this->assertStringContainsString('Cargo Ficha', $joined);
                $this->assertStringContainsString($cargoEsperado, $joined);
            } finally {
                @unlink($temp);
            }
        }
    }

    public function test_cola_vencidas_includes_desacreditado_and_por_vencer(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-13';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        $this->createFicha('888801', 'Desacreditado Activo', EmployeeFichaProfile::STATUS_ACTIVO);
        $this->createFicha('888802', 'Por Vencer Activo', EmployeeFichaProfile::STATUS_ACTIVO);
        $this->createFicha('888803', 'Acreditado Activo', EmployeeFichaProfile::STATUS_ACTIVO);

        $des = AcreditacionAcreditado::factory()->desacreditado()->create([
            'document_number' => '888801',
            'cargo_apo' => 'VIGILANTE',
        ]);
        $por = AcreditacionAcreditado::factory()->porVencer()->create([
            'document_number' => '888802',
            'cargo_apo' => 'VIGILANTE',
        ]);
        $ok = AcreditacionAcreditado::factory()->create([
            'document_number' => '888803',
            'cargo_apo' => 'VIGILANTE',
            'estado' => AcreditacionAcreditado::ESTADO_ACREDITADO,
        ]);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $ids = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_VENCIDAS])
            ->pluck('acreditado_id')
            ->all();

        $this->assertContains($des->id, $ids);
        $this->assertContains($por->id, $ids);
        $this->assertNotContains($ok->id, $ids);
    }

    public function test_colas_acreditado_exclude_desvinculados_but_keep_sin_perfil(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-01';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        $this->createFicha('910001', 'Activo Ausente', EmployeeFichaProfile::STATUS_ACTIVO);
        $this->createFicha('910002', 'Desvinculado Ausente', EmployeeFichaProfile::STATUS_DESVINCULADO);
        $this->createFicha('910004', 'Activo Vencido', EmployeeFichaProfile::STATUS_ACTIVO);
        $this->createFicha('910005', 'Desvinculado Vencido', EmployeeFichaProfile::STATUS_DESVINCULADO);

        $activoAusente = AcreditacionAcreditado::factory()->create([
            'document_number' => '910001',
            'full_name' => 'Activo Ausente',
            'cargo_apo' => 'VIGILANTE',
            'estado' => AcreditacionAcreditado::ESTADO_ACREDITADO,
        ]);
        $desvinculadoAusente = AcreditacionAcreditado::factory()->create([
            'document_number' => '910002',
            'full_name' => 'Desvinculado Ausente',
            'cargo_apo' => 'VIGILANTE',
            'estado' => AcreditacionAcreditado::ESTADO_ACREDITADO,
        ]);
        $sinPerfilAusente = AcreditacionAcreditado::factory()->create([
            'document_number' => '910003',
            'full_name' => 'Sin Perfil Ausente',
            'cargo_apo' => 'VIGILANTE',
            'estado' => AcreditacionAcreditado::ESTADO_ACREDITADO,
        ]);
        $activoVencido = AcreditacionAcreditado::factory()->desacreditado()->create([
            'document_number' => '910004',
            'full_name' => 'Activo Vencido',
            'cargo_apo' => 'VIGILANTE',
        ]);
        $desvinculadoVencido = AcreditacionAcreditado::factory()->desacreditado()->create([
            'document_number' => '910005',
            'full_name' => 'Desvinculado Vencido',
            'cargo_apo' => 'VIGILANTE',
        ]);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $ausenteIds = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_AUSENTE_REPORTE])
            ->pluck('acreditado_id')
            ->all();
        $vencidasIds = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_VENCIDAS])
            ->pluck('acreditado_id')
            ->all();

        $this->assertContains($activoAusente->id, $ausenteIds);
        $this->assertContains($sinPerfilAusente->id, $ausenteIds);
        $this->assertNotContains($desvinculadoAusente->id, $ausenteIds);
        $this->assertContains($activoVencido->id, $vencidasIds);
        $this->assertNotContains($desvinculadoVencido->id, $vencidasIds);
    }

    public function test_normalization_different_suffix_does_not_match(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-12';
        $carga = $this->seedBothOriginsCarga($editor->id, $fecha);

        AcreditacionReporteDiarioFila::factory()->proceso()->create([
            'carga_id' => $carga->id,
            'document_number' => '999901',
            'cargo' => 'Vigilante de seguridad',
        ]);

        $this->createFicha('999901', 'Sufijo Distinto', EmployeeFichaProfile::STATUS_ACTIVO);

        $acreditado = AcreditacionAcreditado::factory()->create([
            'document_number' => '999901',
            'full_name' => 'Sufijo Distinto',
            'cargo_apo' => 'VIGILANTE',
            'estado' => AcreditacionAcreditado::ESTADO_ACREDITADO,
        ]);

        $normalizer = app(AcreditacionCargoMatchNormalizer::class);
        $this->assertFalse(
            $normalizer->cargosMatch('VIGILANTE', 'Vigilante de seguridad'),
        );
        $this->assertTrue(
            $normalizer->cargosMatch('VIGILANTE', 'vigilante '),
        );

        $payload = $this->runAndGetPayload($editor, $fecha);
        $ids = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_AUSENTE_REPORTE])
            ->pluck('acreditado_id')
            ->all();

        $this->assertContains($acreditado->id, $ids);
    }

    public function test_datatable_returns_rows_from_cache_and_caps_length(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-11';
        $this->seedBothOriginsCarga($editor->id, $fecha);
        $this->createFicha('101010', 'DT Uno', EmployeeFichaProfile::STATUS_ACTIVO);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $token = $payload['run_token'];

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'draw' => 1,
                'start' => 0,
                'length' => 500,
            ]))
            ->assertOk()
            ->assertJsonPath('expired', false)
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => '00000000-0000-4000-8000-000000000000',
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'draw' => 2,
                'start' => 0,
                'length' => 10,
            ]))
            ->assertOk()
            ->assertJsonPath('expired', true)
            ->assertJsonPath('recordsTotal', 0);
    }

    public function test_get_validaciones_does_not_auto_execute(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-10';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
            ]))
            ->assertOk()
            ->assertDontSee('Ficha activa sin acreditación', false)
            ->assertSee('Pulse Ejecutar validaciones', false);
    }

    public function test_export_cola_returns_excel_with_valid_token(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-09';
        $this->seedBothOriginsCarga($editor->id, $fecha);
        $this->createFicha('121212', 'Export Uno', EmployeeFichaProfile::STATUS_ACTIVO);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $token = $payload['run_token'];

        $response = $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones.export', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type'),
        );
    }

    public function test_export_cola_applies_document_number_filter(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-08-28';
        $this->seedBothOriginsCarga($editor->id, $fecha);
        $this->createFichaWithRequisitionArea('991001', 'Export Filtro A', 'operaciones', 'Vigilante');
        $this->createFichaWithRequisitionArea('991002', 'Export Filtro B', 'gestion_humana', 'Auxiliar');

        $payload = $this->runAndGetPayload($editor, $fecha);
        $token = $payload['run_token'];

        $response = $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones.export', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'document_number' => '991001',
            ]));

        $response->assertOk();

        $temp = tempnam(sys_get_temp_dir(), 'valfilt');
        $this->assertNotFalse($temp);
        file_put_contents($temp, $response->streamedContent());

        try {
            $spreadsheet = IOFactory::load($temp);
            $sheet = $spreadsheet->getActiveSheet();
            $values = [];
            foreach ($sheet->toArray(null, true, true, true) as $row) {
                $values[] = implode('|', array_map(static fn ($v): string => trim((string) $v), $row));
            }
            $joined = implode("\n", $values);
            $this->assertStringContainsString('991001', $joined);
            $this->assertStringContainsString('Export Filtro A', $joined);
            $this->assertStringNotContainsString('991002', $joined);
            $this->assertStringNotContainsString('Export Filtro B', $joined);
        } finally {
            @unlink($temp);
        }
    }

    public function test_export_cola_applies_multi_cedula_exact_filter(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-08-29';
        $this->seedBothOriginsCarga($editor->id, $fecha);
        $this->createFichaWithRequisitionArea('992001', 'Multi Val A', 'operaciones', 'Vigilante');
        $this->createFichaWithRequisitionArea('992002', 'Multi Val B', 'gestion_humana', 'Auxiliar');
        $this->createFichaWithRequisitionArea('992003', 'Multi Val C', 'operaciones', 'Escolta');

        $payload = $this->runAndGetPayload($editor, $fecha);
        $token = $payload['run_token'];

        $response = $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones.export', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'document_numbers' => '992001,992002',
            ]));

        $response->assertOk();

        $temp = tempnam(sys_get_temp_dir(), 'valmulti');
        $this->assertNotFalse($temp);
        file_put_contents($temp, $response->streamedContent());

        try {
            $spreadsheet = IOFactory::load($temp);
            $sheet = $spreadsheet->getActiveSheet();
            $values = [];
            foreach ($sheet->toArray(null, true, true, true) as $row) {
                $values[] = implode('|', array_map(static fn ($v): string => trim((string) $v), $row));
            }
            $joined = implode("\n", $values);
            $this->assertStringContainsString('992001', $joined);
            $this->assertStringContainsString('992002', $joined);
            $this->assertStringNotContainsString('992003', $joined);
        } finally {
            @unlink($temp);
        }
    }

    public function test_export_consolidated_returns_excel_with_valid_token(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-08';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        $payload = $this->runAndGetPayload($editor, $fecha);

        $response = $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones.export-consolidated', [
                'fecha_reporte' => $fecha,
                'run_token' => $payload['run_token'],
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type'),
        );
    }

    public function test_export_without_token_fails(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-07';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones.export', [
                'fecha_reporte' => $fecha,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
            ]))
            ->assertSessionHasErrors('run_token');

        $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones.export-consolidated', [
                'fecha_reporte' => $fecha,
                'run_token' => '00000000-0000-4000-8000-000000000000',
            ]))
            ->assertRedirect(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
            ]))
            ->assertSessionHas('error');
    }

    public function test_datatable_actions_visible_by_cola(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-06';
        $this->seedBothOriginsCarga($editor->id, $fecha);
        $this->createFicha('131313', 'Acciones Sin', EmployeeFichaProfile::STATUS_ACTIVO);
        $this->createFicha('141414', 'Acciones Ausente', EmployeeFichaProfile::STATUS_ACTIVO);

        $ausente = AcreditacionAcreditado::factory()->create([
            'document_number' => '141414',
            'full_name' => 'Acciones Ausente',
            'cargo_apo' => 'VIGILANTE',
            'estado' => AcreditacionAcreditado::ESTADO_ACREDITADO,
        ]);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $token = $payload['run_token'];

        $sin = $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'draw' => 1,
                'start' => 0,
                'length' => 10,
            ]))
            ->assertOk()
            ->json('data');

        $this->assertNotEmpty($sin);
        $this->assertStringContainsString('js-validaciones-nuevo', (string) ($sin[0]['actions'] ?? ''));
        $this->assertStringNotContainsString('js-validaciones-edit', (string) ($sin[0]['actions'] ?? ''));

        $aus = $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_AUSENTE_REPORTE,
                'draw' => 1,
                'start' => 0,
                'length' => 50,
            ]))
            ->assertOk()
            ->json('data');

        $ausRow = collect($aus)->first(
            fn (array $row): bool => str_contains((string) ($row['actions'] ?? ''), (string) $ausente->id)
                || str_contains(html_entity_decode((string) ($row['document_number'] ?? '')), '141414'),
        );

        $this->assertNotNull($ausRow);
        $this->assertStringContainsString('js-validaciones-edit', (string) ($ausRow['actions'] ?? ''));
        $this->assertStringNotContainsString('js-validaciones-nuevo', (string) ($ausRow['actions'] ?? ''));
    }

    public function test_abrir_ficha_hidden_without_ficha_manage_permission(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-05';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        $entry = PersonalRequisitionFichaEntry::query()->create([
            'hired_document' => '151515',
            'hired_full_name' => 'Con Ficha Entry',
            'moved_to_ficha_at' => now(),
            'moved_to_ficha_by' => $editor->id,
            'created_by' => $editor->id,
        ]);

        EmployeeFichaProfile::query()->create([
            'document_number' => '151515',
            'full_name' => 'Con Ficha Entry',
            'employment_status' => EmployeeFichaProfile::STATUS_ACTIVO,
            'personal_requisition_ficha_entry_id' => $entry->id,
        ]);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $token = $payload['run_token'];

        $data = $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'draw' => 1,
                'start' => 0,
                'length' => 50,
            ]))
            ->assertOk()
            ->json('data');

        $row = collect($data)->first(
            fn (array $r): bool => str_contains(html_entity_decode((string) ($r['document_number'] ?? '')), '151515'),
        );

        $this->assertNotNull($row);
        $this->assertStringNotContainsString('Abrir Ficha', (string) ($row['actions'] ?? ''));
        $this->assertStringNotContainsString('/ficha-empleados/', (string) ($row['actions'] ?? ''));
        $this->assertStringContainsString('js-validaciones-nuevo', (string) ($row['actions'] ?? ''));

        $editor->givePermissionTo([
            'view.board.gestion_humana.ficha_empleados',
            'ficha_empleados.view',
            'ficha_empleados.manage',
        ]);

        $withPerm = $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $token,
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'draw' => 2,
                'start' => 0,
                'length' => 50,
            ]))
            ->assertOk()
            ->json('data');

        $rowWith = collect($withPerm)->first(
            fn (array $r): bool => str_contains(html_entity_decode((string) ($r['document_number'] ?? '')), '151515'),
        );

        $this->assertNotNull($rowWith);
        $this->assertStringContainsString('Abrir Ficha', (string) ($rowWith['actions'] ?? ''));
        $this->assertStringContainsString('/ficha-empleados/', (string) ($rowWith['actions'] ?? ''));
    }

    public function test_future_fecha_on_run_is_rejected(): void
    {
        $editor = $this->editorUser();
        $future = Carbon::now(config('app.timezone'))->addDays(2)->toDateString();

        $this->actingAs($editor)
            ->from(route('gestion-humana.acreditaciones.validaciones'))
            ->post(route('gestion-humana.acreditaciones.validaciones.run'), [
                'fecha_reporte' => $future,
            ])
            ->assertSessionHasErrors('fecha_reporte');
    }

    public function test_pair_present_only_in_proceso_is_not_ausente(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-04';
        $carga = $this->seedBothOriginsCarga($editor->id, $fecha);

        AcreditacionReporteDiarioFila::factory()->proceso()->create([
            'carga_id' => $carga->id,
            'document_number' => '161616',
            'cargo' => 'ESCOLTA',
        ]);

        $presenteProceso = AcreditacionAcreditado::factory()->create([
            'document_number' => '161616',
            'full_name' => 'Solo En Proceso',
            'cargo_apo' => 'ESCOLTA',
            'estado' => AcreditacionAcreditado::ESTADO_ACREDITADO,
        ]);

        $payload = $this->runAndGetPayload($editor, $fecha);
        $ids = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_AUSENTE_REPORTE])
            ->pluck('acreditado_id')
            ->all();

        $this->assertNotContains($presenteProceso->id, $ids);
    }

    public function test_normalization_diacritics_and_spaces_match(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-03';
        $carga = $this->seedBothOriginsCarga($editor->id, $fecha);

        AcreditacionReporteDiarioFila::factory()->proceso()->create([
            'carga_id' => $carga->id,
            'document_number' => '171717',
            'cargo' => '  vigilánte  ',
        ]);

        $acreditado = AcreditacionAcreditado::factory()->create([
            'document_number' => '171717',
            'full_name' => 'Con Tildes',
            'cargo_apo' => 'VIGILANTE',
            'estado' => AcreditacionAcreditado::ESTADO_ACREDITADO,
        ]);

        $normalizer = app(AcreditacionCargoMatchNormalizer::class);
        $this->assertTrue($normalizer->cargosMatch('VIGILANTE', '  vigilánte  '));

        $payload = $this->runAndGetPayload($editor, $fecha);
        $ids = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_AUSENTE_REPORTE])
            ->pluck('acreditado_id')
            ->all();

        $this->assertNotContains($acreditado->id, $ids);
    }

    public function test_datatable_length_minus_one_is_capped_at_max(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-02';
        $maxLength = (int) config('acreditaciones.limits.datatable_max_length', 100);
        $store = app(AcreditacionValidacionesResultStore::class);

        $rows = [];
        for ($i = 0; $i < $maxLength + 25; $i++) {
            $rows[] = [
                'document_number' => (string) (300000 + $i),
                'full_name' => 'Cap Row '.$i,
                'ficha_url' => null,
            ];
        }

        $stored = $store->put($editor->id, $fecha, [
            'fecha_reporte' => $fecha,
            'counts' => [
                AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION => count($rows),
                AcreditacionValidacionesResultStore::COLA_AUSENTE_REPORTE => 0,
                AcreditacionValidacionesResultStore::COLA_EN_PROCESO_YA_ACREDITADO => 0,
                AcreditacionValidacionesResultStore::COLA_VENCIDAS => 0,
            ],
            'colas' => [
                AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION => $rows,
                AcreditacionValidacionesResultStore::COLA_AUSENTE_REPORTE => [],
                AcreditacionValidacionesResultStore::COLA_EN_PROCESO_YA_ACREDITADO => [],
                AcreditacionValidacionesResultStore::COLA_VENCIDAS => [],
            ],
        ]);

        $data = $this->actingAs($editor)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => $stored['run_token'],
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'draw' => 1,
                'start' => 0,
                'length' => -1,
            ]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', count($rows))
            ->json('data');

        $this->assertCount($maxLength, $data);
    }

    public function test_shell_uses_server_side_dt_export_excel_and_no_select2(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-01';
        $this->seedBothOriginsCarga($editor->id, $fecha);
        $payload = $this->runAndGetPayload($editor, $fecha);

        $html = $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
                'run_token' => $payload['run_token'],
            ]))
            ->assertOk()
            ->assertSee('Ficha activa sin acreditación', false)
            ->assertSee('Acreditado ausente del reporte del día', false)
            ->assertSee('EN PROCESO en sistema / ACREDITADO en APO', false)
            ->assertSee('Vencidas / por vencer', false)
            ->assertSee('Cargo Ficha', false)
            ->assertSee('js-validaciones-cola-filters', false)
            ->assertSee('cursos-registros-page__select-col', false)
            ->assertSee('bulk-selectable', false)
            ->assertSee('filter_en_proceso_ya_acreditado_vigencia_apo', false)
            ->assertSee('serverSide: true', false)
            ->assertSee('lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]]', false)
            ->assertDontSee('select2', false)
            ->assertDontSee('excelHtml5', false)
            ->assertSee('validaciones/exportar', false)
            ->assertSee('validaciones/exportar-consolidado', false)
            ->assertSee('Exportar Excel sin filtros (4 colas)', false)
            ->assertSee('Exportar Excel de esta cola con filtros', false)
            ->assertSee('js-validaciones-cola-export', false)
            ->getContent();

        $this->assertStringNotContainsString('lengthMenu: [[10, 25, 50, -1]', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertSame(4, substr_count($html, 'Seleccionar todos los del filtro actual'));
        $this->assertMatchesRegularExpression(
            '/exportar-consolidado\?fecha_reporte=[^"&]+&amp;run_token=/',
            $html,
        );
        $this->assertTrue(class_exists(BaseExport::class));
        $this->assertTrue(method_exists(AcreditacionValidacionesExportService::class, 'exportCola'));
    }

    public function test_viewer_forbidden_on_datatable_and_export(): void
    {
        $viewer = $this->viewerUser();
        $fecha = '2026-08-31';

        $this->actingAs($viewer)
            ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                'fecha_reporte' => $fecha,
                'run_token' => '00000000-0000-4000-8000-000000000000',
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
                'draw' => 1,
                'start' => 0,
                'length' => 10,
            ]))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->get(route('gestion-humana.acreditaciones.validaciones.export', [
                'fecha_reporte' => $fecha,
                'run_token' => '00000000-0000-4000-8000-000000000000',
                'cola' => AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION,
            ]))
            ->assertForbidden();
    }

    public function test_export_consolidated_has_four_sheets(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-08-30';
        $this->seedBothOriginsCarga($editor->id, $fecha);
        $payload = $this->runAndGetPayload($editor, $fecha);

        $response = $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones.export-consolidated', [
                'fecha_reporte' => $fecha,
                'run_token' => $payload['run_token'],
            ]));

        $response->assertOk();

        $temp = tempnam(sys_get_temp_dir(), 'valxlsx');
        $this->assertNotFalse($temp);
        file_put_contents($temp, $response->streamedContent());

        try {
            $spreadsheet = IOFactory::load($temp);
            $this->assertSame(4, $spreadsheet->getSheetCount());
        } finally {
            @unlink($temp);
        }
    }

    public function test_datatable_marks_duplicate_document_numbers_in_all_colas(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-05';
        $this->seedBothOriginsCarga($editor->id, $fecha);

        $stored = app(AcreditacionValidacionesResultStore::class)->put($editor->id, $fecha, [
            'fecha_reporte' => $fecha,
            'counts' => [
                AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION => 3,
                AcreditacionValidacionesResultStore::COLA_AUSENTE_REPORTE => 3,
                AcreditacionValidacionesResultStore::COLA_EN_PROCESO_YA_ACREDITADO => 3,
                AcreditacionValidacionesResultStore::COLA_VENCIDAS => 3,
            ],
            'colas' => [
                AcreditacionValidacionesResultStore::COLA_SIN_ACREDITACION => [
                    [
                        'document_number' => 'DUP-VAL',
                        'full_name' => 'Dup A',
                        'cargo' => 'Vigilante',
                        'personal_tipo' => 'OPERATIVO',
                    ],
                    [
                        'document_number' => 'DUP-VAL',
                        'full_name' => 'Dup A',
                        'cargo' => 'Escolta',
                        'personal_tipo' => 'OPERATIVO',
                    ],
                    [
                        'document_number' => 'UNIQ-VAL',
                        'full_name' => 'Unico',
                        'cargo' => 'Vigilante',
                        'personal_tipo' => 'OPERATIVO',
                    ],
                ],
                AcreditacionValidacionesResultStore::COLA_AUSENTE_REPORTE => [
                    [
                        'acreditado_id' => 1,
                        'document_number' => 'DUP-VAL',
                        'full_name' => 'Dup A',
                        'cargo' => 'Vigilante',
                        'cargo_apo' => 'VIGILANTE',
                        'estado' => 'ACREDITADO',
                        'estado_label' => 'ACREDITADO',
                    ],
                    [
                        'acreditado_id' => 2,
                        'document_number' => 'DUP-VAL',
                        'full_name' => 'Dup A',
                        'cargo' => 'Escolta',
                        'cargo_apo' => 'ESCOLTA',
                        'estado' => 'ACREDITADO',
                        'estado_label' => 'ACREDITADO',
                    ],
                    [
                        'acreditado_id' => 3,
                        'document_number' => 'UNIQ-VAL',
                        'full_name' => 'Unico',
                        'cargo' => 'Vigilante',
                        'cargo_apo' => 'VIGILANTE',
                        'estado' => 'ACREDITADO',
                        'estado_label' => 'ACREDITADO',
                    ],
                ],
                AcreditacionValidacionesResultStore::COLA_EN_PROCESO_YA_ACREDITADO => [
                    [
                        'acreditado_id' => 4,
                        'document_number' => 'DUP-VAL',
                        'full_name' => 'Dup A',
                        'cargo_apo' => 'VIGILANTE',
                        'estado' => 'EN PROCESO',
                        'estado_label' => 'EN PROCESO',
                        'fecha_solicitud' => '01/01/26',
                        'vigencia_apo' => '01/06/27',
                    ],
                    [
                        'acreditado_id' => 5,
                        'document_number' => 'DUP-VAL',
                        'full_name' => 'Dup A',
                        'cargo_apo' => 'ESCOLTA',
                        'estado' => 'EN PROCESO',
                        'estado_label' => 'EN PROCESO',
                        'fecha_solicitud' => '01/01/26',
                        'vigencia_apo' => '01/06/27',
                    ],
                    [
                        'acreditado_id' => 6,
                        'document_number' => 'UNIQ-VAL',
                        'full_name' => 'Unico',
                        'cargo_apo' => 'VIGILANTE',
                        'estado' => 'EN PROCESO',
                        'estado_label' => 'EN PROCESO',
                        'fecha_solicitud' => '01/01/26',
                        'vigencia_apo' => '01/06/27',
                    ],
                ],
                AcreditacionValidacionesResultStore::COLA_VENCIDAS => [
                    [
                        'acreditado_id' => 7,
                        'document_number' => 'DUP-VAL',
                        'full_name' => 'Dup A',
                        'cargo_apo' => 'VIGILANTE',
                        'estado' => 'DESACREDITADO',
                        'estado_label' => 'DESACREDITADO',
                        'vigencia_acr' => '01/01/25',
                    ],
                    [
                        'acreditado_id' => 8,
                        'document_number' => 'DUP-VAL',
                        'full_name' => 'Dup A',
                        'cargo_apo' => 'ESCOLTA',
                        'estado' => 'DESACREDITADO',
                        'estado_label' => 'DESACREDITADO',
                        'vigencia_acr' => '01/01/25',
                    ],
                    [
                        'acreditado_id' => 9,
                        'document_number' => 'UNIQ-VAL',
                        'full_name' => 'Unico',
                        'cargo_apo' => 'VIGILANTE',
                        'estado' => 'DESACREDITADO',
                        'estado_label' => 'DESACREDITADO',
                        'vigencia_acr' => '01/01/25',
                    ],
                ],
            ],
        ]);

        $token = $stored['run_token'];

        foreach (AcreditacionValidacionesResultStore::COLAS as $cola) {
            $rows = collect(
                $this->actingAs($editor)
                    ->getJson(route('gestion-humana.acreditaciones.validaciones.datatable', [
                        'fecha_reporte' => $fecha,
                        'run_token' => $token,
                        'cola' => $cola,
                        'draw' => 1,
                        'start' => 0,
                        'length' => 25,
                    ]))
                    ->assertOk()
                    ->assertJsonPath('recordsFiltered', 3)
                    ->json('data')
            );

            $dupRows = $rows->filter(
                fn (array $row): bool => str_contains((string) ($row['document_number'] ?? ''), 'DUP-VAL'),
            );
            $uniqRows = $rows->filter(
                fn (array $row): bool => str_contains((string) ($row['document_number'] ?? ''), 'UNIQ-VAL'),
            );

            $this->assertSame(2, $dupRows->count(), "Cola {$cola}: se esperaban 2 filas DUP-VAL");
            $this->assertSame(1, $uniqRows->count(), "Cola {$cola}: se esperaba 1 fila UNIQ-VAL");

            foreach ($dupRows as $row) {
                $this->assertStringContainsString(
                    'gh-cedula-duplicate',
                    (string) ($row['document_number'] ?? ''),
                    "Cola {$cola}: cédula duplicada sin marca roja",
                );
            }

            foreach ($uniqRows as $row) {
                $this->assertStringNotContainsString(
                    'gh-cedula-duplicate',
                    (string) ($row['document_number'] ?? ''),
                    "Cola {$cola}: cédula única marcada como duplicada",
                );
            }
        }
    }

    public function test_shell_exposes_bulk_update_for_ausente_and_en_proceso_colas(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-04';
        $this->seedBothOriginsCarga($editor->id, $fecha);
        $payload = $this->runAndGetPayload($editor, $fecha);

        $html = $this->actingAs($editor)
            ->get(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
                'run_token' => $payload['run_token'],
            ]))
            ->assertOk()
            ->assertSee('Actualizar seleccionados', false)
            ->assertSee('bulkUpdateUrl', false)
            ->assertSee('js-bulk-renovacion-select', false)
            ->getContent();

        // Un botón por cada cola habilitada (ausente del reporte + EN PROCESO / ACREDITADO).
        $this->assertSame(2, substr_count($html, 'title="Actualizar seleccionados"'));
    }

    public function test_bulk_update_from_validaciones_updates_selected_acreditados_and_returns_to_run(): void
    {
        $editor = $this->editorUser();
        $fecha = '2026-09-19';
        $carga = $this->seedBothOriginsCarga($editor->id, $fecha);

        $ausente = AcreditacionAcreditado::factory()->create([
            'document_number' => '880101',
            'full_name' => 'Ausente Bulk',
            'cargo_apo' => 'VIGILANTE',
            'estado' => AcreditacionAcreditado::ESTADO_ACREDITADO,
            'vigencia_acr' => '2027-01-01',
        ]);

        AcreditacionReporteDiarioFila::factory()->acreditado()->create([
            'carga_id' => $carga->id,
            'document_number' => '880102',
            'cargo' => 'ESCOLTA',
            'vigencia_acr' => '2027-06-01',
        ]);
        $this->createFicha('880102', 'En Proceso Bulk', EmployeeFichaProfile::STATUS_ACTIVO);

        $enProceso = AcreditacionAcreditado::factory()->enProceso()->create([
            'document_number' => '880102',
            'full_name' => 'En Proceso Bulk',
            'cargo_apo' => 'ESCOLTA',
            'vigencia_acr' => null,
        ]);

        $payload = $this->runAndGetPayload($editor, $fecha);

        $ausenteIds = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_AUSENTE_REPORTE])
            ->pluck('acreditado_id')
            ->all();
        $enProcesoIds = collect($payload['colas'][AcreditacionValidacionesResultStore::COLA_EN_PROCESO_YA_ACREDITADO])
            ->pluck('acreditado_id')
            ->all();

        $this->assertContains($ausente->id, $ausenteIds);
        $this->assertContains($enProceso->id, $enProcesoIds);

        $this->actingAs($editor)
            ->post(route('gestion-humana.acreditaciones.acreditados.bulk-update'), [
                'ids' => [$ausente->id, $enProceso->id],
                'fecha_solicitud' => '2026-09-20',
                'observaciones' => 'Carga masiva desde validaciones',
                '_return_context' => 'validaciones',
                '_return_fecha_reporte' => $fecha,
                '_return_run_token' => $payload['run_token'],
            ])
            ->assertRedirect(route('gestion-humana.acreditaciones.validaciones', [
                'fecha_reporte' => $fecha,
                'run_token' => $payload['run_token'],
            ]))
            ->assertSessionHas('status');

        $ausente->refresh();
        $enProceso->refresh();

        $this->assertSame('Carga masiva desde validaciones', $ausente->observaciones);
        $this->assertSame('Carga masiva desde validaciones', $enProceso->observaciones);
        $this->assertSame('2026-09-20', optional($ausente->fecha_solicitud)?->format('Y-m-d'));
        $this->assertSame('2026-09-20', optional($enProceso->fecha_solicitud)?->format('Y-m-d'));
        $this->assertSame(AcreditacionAcreditado::ESTADO_EN_PROCESO, $ausente->estado);
        $this->assertSame(AcreditacionAcreditado::ESTADO_EN_PROCESO, $enProceso->estado);
        $this->assertSame($editor->id, (int) $ausente->updated_by);
        $this->assertSame($editor->id, (int) $enProceso->updated_by);
    }

    /**
     * @return array{
     *     run_token: string,
     *     fecha_reporte: string,
     *     user_id: int,
     *     created_at: string,
     *     counts: array<string, int>,
     *     colas: array<string, list<array<string, mixed>>>
     * }
     */
    private function runAndGetPayload(User $editor, string $fecha): array
    {
        $response = $this->actingAs($editor)
            ->post(route('gestion-humana.acreditaciones.validaciones.run'), [
                'fecha_reporte' => $fecha,
            ]);

        $response->assertRedirect();
        parse_str(parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY) ?: '', $query);
        $token = (string) ($query['run_token'] ?? '');
        $this->assertNotSame('', $token);

        $payload = app(AcreditacionValidacionesResultStore::class)->get($editor->id, $fecha, $token);
        $this->assertNotNull($payload);

        return $payload;
    }

    private function seedBothOriginsCarga(int $userId, string $fecha): AcreditacionReporteDiarioCarga
    {
        return AcreditacionReporteDiarioCarga::factory()
            ->withProceso($userId, 1)
            ->withAcreditado($userId, 1)
            ->create(['fecha_reporte' => $fecha]);
    }

    private function createFicha(
        string $documentNumber,
        string $fullName,
        string $employmentStatus = EmployeeFichaProfile::STATUS_ACTIVO,
        array $overrides = [],
    ): EmployeeFichaProfile {
        return EmployeeFichaProfile::query()->create(array_merge([
            'document_number' => $documentNumber,
            'full_name' => $fullName,
            'employment_status' => $employmentStatus,
        ], $overrides));
    }

    private function createFichaWithRequisitionArea(
        string $documentNumber,
        string $fullName,
        string $operatingAreaKey,
        string $positionName,
    ): EmployeeFichaProfile {
        $requisition = PersonalRequisition::query()->create([
            'code' => 'REQ-AV-'.uniqid(),
            'requested_by' => User::factory()->create(['must_change_password' => false])->id,
            'request_date' => now()->toDateString(),
            'leader_name' => 'Leader Test',
            'requesting_area_key' => 'gestion_humana',
            'position_id' => RequisitionPosition::query()->firstOrFail()->id,
            'sex' => 'masculino',
            'quantity' => 1,
            'operating_area_key' => $operatingAreaKey,
            'request_reason_id' => RequisitionRequestReason::query()->firstOrFail()->id,
            'client_id' => RequisitionClient::query()->firstOrFail()->id,
            'city_id' => RequisitionCity::query()->firstOrFail()->id,
            'client_type_id' => RequisitionClientType::query()->firstOrFail()->id,
            'programming_type_id' => RequisitionProgrammingType::query()->firstOrFail()->id,
            'uniform_id' => RequisitionUniform::query()->firstOrFail()->id,
            'required_profile' => 'Perfil de prueba.',
            'service_structure' => 'Turno de prueba.',
            'cost_center' => 'CC-AV',
            'status' => PersonalRequisition::STATUS_CONTRATADO,
            'status_changed_at' => now(),
        ]);

        $mover = User::factory()->create(['must_change_password' => false]);
        $entry = PersonalRequisitionFichaEntry::query()->create([
            'personal_requisition_id' => $requisition->id,
            'hired_document' => $documentNumber,
            'hired_full_name' => $fullName,
            'moved_to_ficha_at' => now(),
            'moved_to_ficha_by' => $mover->id,
            'created_by' => $mover->id,
        ]);

        return EmployeeFichaProfile::query()->create([
            'personal_requisition_ficha_entry_id' => $entry->id,
            'document_number' => $documentNumber,
            'full_name' => $fullName,
            'employment_status' => EmployeeFichaProfile::STATUS_ACTIVO,
            'position_name' => $positionName,
        ]);
    }

    private function viewerUser(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo([
            'view.board.gestion_humana.acreditaciones',
            'acreditaciones.view',
        ]);

        return $user;
    }

    private function editorUser(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo([
            'view.board.gestion_humana.acreditaciones',
            'acreditaciones.view',
            'acreditaciones.edit',
        ]);

        return $user;
    }
}
