<?php

namespace Tests\Feature\GestionHumana;

use App\Models\AuditLog;
use App\Models\CommercialClientGroup;
use App\Models\PayrollCatalogItem;
use App\Models\ReportesNovedadesIncapacidad;
use App\Models\ReportesNovedadesVacacion;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportesNovedadesIncapacidadesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        PermissionCatalog::sync();
        Config::set('audit.enabled', true);
        Config::set('audit.queue', false);
    }

    public function test_incapacidades_crud_review_ownership_and_export(): void
    {
        $editor = $this->editorUser();
        $reviewer = $this->reviewerUser();

        $this->actingAs($editor)
            ->get(route('gestion-humana.reportes-novedades.incapacidades'))
            ->assertOk()
            ->assertSee('Incapacidades', false)
            ->assertSee('Extemporánea', false)
            ->assertSee('Obs. devolución', false)
            ->assertSee('name="extemporanea"', false)
            ->assertDontSee('listado y formularios en preparación', false);

        $this->actingAs($editor)
            ->post(route('gestion-humana.reportes-novedades.incapacidades.store'), $this->payload([
                'document_number' => '5005005005',
                'employee_name' => 'Incap GH',
            ]))
            ->assertRedirect(route('gestion-humana.reportes-novedades.incapacidades'));

        $row = ReportesNovedadesIncapacidad::query()->where('document_number', '5005005005')->firstOrFail();
        $this->assertSame('EG', $row->tipo_incapacidad);
        $this->assertNull($row->observacion_nomina);
        $this->assertSame(
            (int) Carbon::parse('2026-09-01')->startOfDay()->diffInDays(now()->startOfDay(), false),
            $row->dias_entrega
        );

        $this->actingAs($editor)
            ->from(route('gestion-humana.reportes-novedades.incapacidades'))
            ->post(route('gestion-humana.reportes-novedades.incapacidades.store'), $this->payload([
                'tipo_incapacidad' => 'INVALIDO',
            ]))
            ->assertSessionHasErrors('tipo_incapacidad');

        $this->actingAs($editor)
            ->patch(route('gestion-humana.reportes-novedades.incapacidades.update', $row), array_merge(
                $this->payload([
                    'document_number' => '5005005005',
                    'employee_name' => 'Incap Editada',
                    'tipo_incapacidad' => 'ARL',
                    'fecha_envio_final' => '2026-09-05',
                ]),
                [
                    'observacion_nomina' => 'No debe',
                    'dias_entrega' => 9,
                ]
            ))
            ->assertRedirect();

        $row->refresh();
        $this->assertSame('Incap Editada', $row->employee_name);
        $this->assertSame('ARL', $row->tipo_incapacidad);
        $this->assertNull($row->observacion_nomina);
        $this->assertSame(4, $row->dias_entrega);

        $this->actingAs($reviewer)
            ->patch(route('gestion-humana.reportes-novedades.incapacidades.review', $row), [
                'observacion_nomina' => 'OK Nomina',
                'dias_entrega' => 2,
                'employee_name' => 'Hack',
                'tipo_incapacidad' => 'LM',
            ])
            ->assertRedirect();

        $row->refresh();
        $this->assertSame('OK Nomina', $row->observacion_nomina);
        $this->assertSame(4, $row->dias_entrega);
        $this->assertSame('Incap Editada', $row->employee_name);
        $this->assertSame('ARL', $row->tipo_incapacidad);

        $this->actingAs($reviewer)
            ->post(route('gestion-humana.reportes-novedades.incapacidades.store'), $this->payload())
            ->assertForbidden();

        $this->actingAs($reviewer)
            ->delete(route('gestion-humana.reportes-novedades.incapacidades.destroy', $row))
            ->assertForbidden();

        $this->actingAs($reviewer)
            ->get(route('gestion-humana.reportes-novedades.incapacidades.export'))
            ->assertOk();

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.reportes-novedades.incapacidades.historial', ['id' => $row->id]))
            ->assertOk()
            ->assertJsonStructure(['data']);

        $this->actingAs($editor)
            ->delete(route('gestion-humana.reportes-novedades.incapacidades.destroy', $row))
            ->assertRedirect();

        $this->assertDatabaseMissing('reportes_novedades_incapacidades', ['id' => $row->id]);
    }

    public function test_store_and_destroy_preserve_list_period_filters_on_redirect(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-09-10 12:00:00'));

        $editor = $this->editorUser();
        $listUrl = route('gestion-humana.reportes-novedades.incapacidades', [
            'mes' => '2025-11',
            'quincena' => '1',
        ]);

        $this->actingAs($editor)
            ->from($listUrl)
            ->post(route('gestion-humana.reportes-novedades.incapacidades.store'), array_merge(
                $this->payload(['document_number' => '6006006006', 'employee_name' => 'FILTRO PERIODO']),
                ['mes' => '2025-11', 'quincena' => '1']
            ))
            ->assertRedirect($listUrl);

        $row = ReportesNovedadesIncapacidad::query()->where('document_number', '6006006006')->firstOrFail();

        $this->actingAs($editor)
            ->from($listUrl)
            ->delete(route('gestion-humana.reportes-novedades.incapacidades.destroy', $row), [
                'mes' => '2025-11',
                'quincena' => '1',
            ])
            ->assertRedirect($listUrl);

        Carbon::setTestNow();
    }

    public function test_incapacidades_adjuntos_upload_consult_and_delete_with_permissions(): void
    {
        Storage::fake('local');

        $editor = $this->editorUser();
        $reviewer = $this->reviewerUser();
        $viewer = $this->viewerUser();

        $this->actingAs($editor)
            ->post(route('gestion-humana.reportes-novedades.incapacidades.store'), $this->payload([
                'document_number' => '5005005006',
                'employee_name' => 'Incap Adjuntos',
            ]))
            ->assertRedirect();

        $row = ReportesNovedadesIncapacidad::query()->where('document_number', '5005005006')->firstOrFail();

        $this->actingAs($editor)
            ->postJson(route('gestion-humana.reportes-novedades.incapacidades.attachments.store', $row), [
                'attachments' => [
                    UploadedFile::fake()->create('soporte.pdf', 120, 'application/pdf'),
                    UploadedFile::fake()->image('foto.jpg'),
                ],
            ])
            ->assertOk()
            ->assertJsonPath('can_edit', true)
            ->assertJsonCount(2, 'data');

        $pdf = $row->adjuntos()->where('original_name', 'soporte.pdf')->firstOrFail();
        $jpg = $row->adjuntos()->where('original_name', 'foto.jpg')->firstOrFail();
        $this->assertSame($editor->id, $pdf->uploaded_by);
        Storage::disk('local')->assertExists($pdf->stored_path);
        Storage::disk('local')->assertExists($jpg->stored_path);

        $this->actingAs($editor)
            ->postJson(route('gestion-humana.reportes-novedades.incapacidades.attachments.store', $row), [
                'attachments' => [
                    UploadedFile::fake()->create('nota.txt', 10, 'text/plain'),
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attachments.0');

        $this->actingAs($reviewer)
            ->postJson(route('gestion-humana.reportes-novedades.incapacidades.attachments.store', $row), [
                'attachments' => [UploadedFile::fake()->create('nomina.pdf', 20, 'application/pdf')],
            ])
            ->assertForbidden();

        $this->actingAs($viewer)
            ->postJson(route('gestion-humana.reportes-novedades.incapacidades.attachments.store', $row), [
                'attachments' => [UploadedFile::fake()->create('consulta.pdf', 20, 'application/pdf')],
            ])
            ->assertForbidden();

        $this->actingAs($reviewer)
            ->getJson(route('gestion-humana.reportes-novedades.incapacidades.attachments.index', $row))
            ->assertOk()
            ->assertJsonPath('can_edit', false)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.delete_url', null)
            ->assertJsonPath('data.0.preview_url', route('gestion-humana.reportes-novedades.incapacidades.attachments.preview', [$row, $pdf]));

        $this->actingAs($viewer)
            ->getJson(route('gestion-humana.reportes-novedades.incapacidades.attachments.index', $row))
            ->assertOk()
            ->assertJsonPath('can_edit', false);

        $this->actingAs($reviewer)
            ->get(route('gestion-humana.reportes-novedades.incapacidades.attachments.download', [$row, $pdf]))
            ->assertOk()
            ->assertDownload('soporte.pdf');

        $this->actingAs($viewer)
            ->get(route('gestion-humana.reportes-novedades.incapacidades.attachments.download', [$row, $jpg]))
            ->assertOk()
            ->assertDownload('foto.jpg');

        $previewPdf = $this->actingAs($reviewer)
            ->get(route('gestion-humana.reportes-novedades.incapacidades.attachments.preview', [$row, $pdf]));
        $previewPdf->assertOk();
        $this->assertStringContainsString('inline', (string) $previewPdf->headers->get('content-disposition'));

        $previewJpg = $this->actingAs($viewer)
            ->get(route('gestion-humana.reportes-novedades.incapacidades.attachments.preview', [$row, $jpg]));
        $previewJpg->assertOk();
        $this->assertStringContainsString('inline', (string) $previewJpg->headers->get('content-disposition'));

        $this->actingAs($reviewer)
            ->deleteJson(route('gestion-humana.reportes-novedades.incapacidades.attachments.destroy', [$row, $pdf]))
            ->assertForbidden();

        $this->actingAs($editor)
            ->post(route('gestion-humana.reportes-novedades.incapacidades.store'), $this->payload([
                'document_number' => '5005005007',
                'employee_name' => 'Otra Incap',
            ]))
            ->assertRedirect();

        $other = ReportesNovedadesIncapacidad::query()->where('document_number', '5005005007')->firstOrFail();

        $this->actingAs($editor)
            ->get(route('gestion-humana.reportes-novedades.incapacidades.attachments.download', [$other, $pdf]))
            ->assertNotFound();

        $this->actingAs($editor)
            ->get(route('gestion-humana.reportes-novedades.incapacidades.attachments.preview', [$other, $pdf]))
            ->assertNotFound();

        $this->actingAs($editor)
            ->deleteJson(route('gestion-humana.reportes-novedades.incapacidades.attachments.destroy', [$row, $pdf]))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertDatabaseMissing('reportes_novedades_incapacidad_adjuntos', ['id' => $pdf->id]);
        Storage::disk('local')->assertMissing($pdf->stored_path);

        $jpgPath = $jpg->stored_path;

        $this->actingAs($editor)
            ->delete(route('gestion-humana.reportes-novedades.incapacidades.destroy', $row))
            ->assertRedirect();

        $this->assertDatabaseMissing('reportes_novedades_incapacidad_adjuntos', ['id' => $jpg->id]);
        Storage::disk('local')->assertMissing($jpgPath);
    }

    public function test_incapacidades_datatable_filters_by_extemporanea(): void
    {
        $editor = $this->editorUser();

        ReportesNovedadesIncapacidad::query()->create([
            'document_number' => '6116116116',
            'employee_name' => 'NO EXTEMP',
            'tipo_incapacidad' => 'EG',
            'dias' => 3,
            'fecha_inicio' => '2026-09-01',
            'fecha_fin' => '2026-09-03',
            'extemporanea' => false,
            'created_by' => $editor->id,
            'updated_by' => $editor->id,
        ]);
        ReportesNovedadesIncapacidad::query()->create([
            'document_number' => '6226226226',
            'employee_name' => 'SI EXTEMP',
            'tipo_incapacidad' => 'EG',
            'dias' => 3,
            'fecha_inicio' => '2026-09-10',
            'fecha_fin' => '2026-09-12',
            'extemporanea' => true,
            'observacion_devolucion' => 'Soporte entregado tarde',
            'created_by' => $editor->id,
            'updated_by' => $editor->id,
        ]);

        $range = [
            'fecha_desde' => '2026-09-01',
            'fecha_hasta' => '2026-09-30',
        ];

        $all = $this->actingAs($editor)
            ->getJson(route('gestion-humana.reportes-novedades.incapacidades.datatable', $range))
            ->assertOk();
        $this->assertSame(2, $all->json('recordsFiltered'));

        $onlyYes = $this->actingAs($editor)
            ->getJson(route('gestion-humana.reportes-novedades.incapacidades.datatable', array_merge($range, [
                'extemporanea' => '1',
            ])))
            ->assertOk();
        $this->assertSame(1, $onlyYes->json('recordsFiltered'));
        $this->assertStringContainsString('SI EXTEMP', (string) $onlyYes->json('data.0.1'));
        $this->assertStringContainsString('Sí', (string) $onlyYes->json('data.0.11'));
        $this->assertStringContainsString('Soporte entregado tarde', (string) $onlyYes->json('data.0.12'));

        $onlyNo = $this->actingAs($editor)
            ->getJson(route('gestion-humana.reportes-novedades.incapacidades.datatable', array_merge($range, [
                'extemporanea' => '0',
            ])))
            ->assertOk();
        $this->assertSame(1, $onlyNo->json('recordsFiltered'));
        $this->assertStringContainsString('NO EXTEMP', (string) $onlyNo->json('data.0.1'));

        $this->actingAs($editor)
            ->get(route('gestion-humana.reportes-novedades.incapacidades', array_merge($range, [
                'extemporanea' => '1',
            ])))
            ->assertOk()
            ->assertSee('extemporanea=1', false)
            ->assertSee('Activos', false);
    }

    /**
     * El catálogo real tiene códigos distintos con el mismo nombre (GUARDA / GUARDA SJ).
     * El selector no debe repetir la opción.
     */
    public function test_cargo_options_are_unique_by_name(): void
    {
        $editor = $this->editorUser();

        foreach ([['009', 'GUARDA'], ['049', 'GUARDA'], ['007', 'ESCOLTA']] as [$code, $name]) {
            PayrollCatalogItem::query()->create([
                'catalog_type' => 'position',
                'code' => $code,
                'name' => $name,
                'is_active' => true,
                'sort_order' => 0,
            ]);
        }

        $response = $this->actingAs($editor)
            ->get(route('gestion-humana.reportes-novedades.incapacidades'))
            ->assertOk();

        $cargoOptions = $response->viewData('cargoOptions');
        $values = array_column($cargoOptions, 'value');

        $this->assertSame($values, array_unique($values), 'Las opciones de cargo no deben repetirse.');
        $this->assertSame(['ESCOLTA', 'GUARDA'], $values);
    }

    /**
     * El modal de alta elige Cargo y Centro de trabajo desde los catálogos de Ficha.
     */
    public function test_create_modal_uses_catalogs_for_cargo_and_work_center(): void
    {
        $editor = $this->editorUser();

        PayrollCatalogItem::query()->create([
            'catalog_type' => 'position',
            'code' => 'GUARDIA',
            'name' => 'GUARDIA DE SEGURIDAD',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        PayrollCatalogItem::query()->create([
            'catalog_type' => PayrollCatalogItem::TYPE_WORK_CENTER,
            'code' => 'WC-OP',
            'name' => 'OPERACIONES',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Un registro inactivo no debe ofrecerse en el selector.
        PayrollCatalogItem::query()->create([
            'catalog_type' => 'position',
            'code' => 'OLD',
            'name' => 'CARGO INACTIVO',
            'is_active' => false,
            'sort_order' => 2,
        ]);

        $response = $this->actingAs($editor)
            ->get(route('gestion-humana.reportes-novedades.incapacidades'))
            ->assertOk();

        $cargoOptions = $response->viewData('cargoOptions');
        $workCenterOptions = $response->viewData('workCenterOptions');

        $this->assertSame(['GUARDIA DE SEGURIDAD'], array_column($cargoOptions, 'value'));
        $this->assertSame(['OPERACIONES'], array_column($workCenterOptions, 'value'));

        // Ambos campos se renderizan como searchable-select con su name.
        $response->assertSee('name="cargo"', false)
            ->assertSee('name="destino"', false)
            ->assertSee('create_cargo', false)
            ->assertSee('create_destino', false);
    }

    /**
     * Al guardar se persiste el texto del catálogo elegido.
     */
    public function test_incapacidad_store_persists_catalog_cargo_and_work_center(): void
    {
        $editor = $this->editorUser();

        PayrollCatalogItem::query()->create([
            'catalog_type' => 'position',
            'code' => 'GUARDIA',
            'name' => 'GUARDIA DE SEGURIDAD',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        PayrollCatalogItem::query()->create([
            'catalog_type' => PayrollCatalogItem::TYPE_WORK_CENTER,
            'code' => 'WC-OP',
            'name' => 'OPERACIONES',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->actingAs($editor)
            ->post(route('gestion-humana.reportes-novedades.incapacidades.store'), $this->payload([
                'document_number' => '6060606060',
                'cargo' => 'GUARDIA DE SEGURIDAD',
                'destino' => 'OPERACIONES',
            ]))
            ->assertRedirect();

        $row = ReportesNovedadesIncapacidad::query()
            ->where('document_number', '6060606060')
            ->firstOrFail();

        $this->assertSame('GUARDIA DE SEGURIDAD', $row->cargo);
        $this->assertSame('OPERACIONES', $row->destino);
    }

    private function editorUser(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo('reportes_novedades.incapacidades.edit');

        return $user;
    }

    private function reviewerUser(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo('reportes_novedades.incapacidades.review');

        return $user;
    }

    private function viewerUser(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo('reportes_novedades.incapacidades.view');

        return $user;
    }

    /**
     * Columna «Grupo»: se resuelve desde el catálogo de centros de trabajo (work_center).
     */
    public function test_incapacidades_datatable_shows_work_center_group(): void
    {
        $editor = $this->editorUser();

        $grupo = CommercialClientGroup::query()->where('name', 'GRUPO')->firstOrFail();
        $externo = CommercialClientGroup::query()->where('name', 'EXTERNO')->firstOrFail();

        PayrollCatalogItem::query()->create([
            'catalog_type' => PayrollCatalogItem::TYPE_WORK_CENTER,
            'code' => 'WC001',
            'name' => 'OPERACIONES',
            'commercial_client_group_id' => $externo->id,
        ]);

        PayrollCatalogItem::query()->create([
            'catalog_type' => PayrollCatalogItem::TYPE_WORK_CENTER,
            'code' => 'WC002',
            'name' => 'EDIFICIO CENTRAL',
            'commercial_client_group_id' => $grupo->id,
        ]);

        // Centro sin grupo: la celda debe mostrar guion.
        PayrollCatalogItem::query()->create([
            'catalog_type' => PayrollCatalogItem::TYPE_WORK_CENTER,
            'code' => 'WC003',
            'name' => 'CENTRO SIN GRUPO',
        ]);

        foreach (['OPERACIONES', 'EDIFICIO CENTRAL', 'CENTRO SIN GRUPO', 'NO REGISTRADO'] as $i => $destino) {
            ReportesNovedadesIncapacidad::query()->create([
                'document_number' => '77000000'.$i,
                'employee_name' => 'EMPLEADO '.$i,
                'cargo' => 'GUARDIA',
                'destino' => $destino,
                'tipo_incapacidad' => 'EG',
                'dias' => 2,
                'fecha_inicio' => '2026-09-0'.($i + 1),
                'fecha_fin' => '2026-09-0'.($i + 2),
                'extemporanea' => false,
            ]);
        }

        $response = $this->actingAs($editor)
            ->getJson(route('gestion-humana.reportes-novedades.incapacidades.datatable', [
                'fecha_desde' => '2026-09-01',
                'fecha_hasta' => '2026-09-30',
                'order' => [['column' => 1, 'dir' => 'asc']],
            ]))
            ->assertOk();

        $grupos = collect($response->json('data'))
            ->mapWithKeys(fn (array $row) => [$row[1] => trim(strip_tags((string) $row[4]))])
            ->all();

        $this->assertSame('EXTERNO', $grupos['EMPLEADO 0']);
        $this->assertSame('GRUPO', $grupos['EMPLEADO 1']);
        $this->assertSame('—', $grupos['EMPLEADO 2']);
        $this->assertSame('—', $grupos['EMPLEADO 3']);

        // Al reasignar el grupo del centro, el listado refleja el valor nuevo (cruce en vivo).
        PayrollCatalogItem::query()
            ->where('catalog_type', PayrollCatalogItem::TYPE_WORK_CENTER)
            ->where('code', 'WC001')
            ->firstOrFail()
            ->update(['commercial_client_group_id' => $grupo->id]);

        $actualizado = $this->actingAs($editor)
            ->getJson(route('gestion-humana.reportes-novedades.incapacidades.datatable', [
                'fecha_desde' => '2026-09-01',
                'fecha_hasta' => '2026-09-01',
            ]))
            ->assertOk();

        $this->assertSame('GRUPO', trim(strip_tags((string) $actualizado->json('data.0.4'))));
    }

    /**
     * Ordenar por la columna Grupo (índice 4) respeta la dirección pedida.
     */
    public function test_incapacidades_datatable_orders_by_work_center_group(): void
    {
        $editor = $this->editorUser();

        $grupo = CommercialClientGroup::query()->where('name', 'GRUPO')->firstOrFail();
        $externo = CommercialClientGroup::query()->where('name', 'EXTERNO')->firstOrFail();

        PayrollCatalogItem::query()->create([
            'catalog_type' => PayrollCatalogItem::TYPE_WORK_CENTER,
            'code' => 'AAA001',
            'name' => 'CENTRO EXTERNO',
            'commercial_client_group_id' => $externo->id,
        ]);

        PayrollCatalogItem::query()->create([
            'catalog_type' => PayrollCatalogItem::TYPE_WORK_CENTER,
            'code' => 'ZZZ001',
            'name' => 'CENTRO GRUPO',
            'commercial_client_group_id' => $grupo->id,
        ]);

        foreach (['CENTRO EXTERNO', 'CENTRO GRUPO'] as $i => $destino) {
            ReportesNovedadesIncapacidad::query()->create([
                'document_number' => '88000000'.$i,
                'employee_name' => 'EMPLEADO '.$i,
                'destino' => $destino,
                'tipo_incapacidad' => 'EG',
                'dias' => 2,
                'fecha_inicio' => '2026-09-05',
                'fecha_fin' => '2026-09-06',
                'extemporanea' => false,
            ]);
        }

        $asc = $this->actingAs($editor)
            ->getJson(route('gestion-humana.reportes-novedades.incapacidades.datatable', [
                'fecha_desde' => '2026-09-01',
                'fecha_hasta' => '2026-09-30',
                'order' => [['column' => 4, 'dir' => 'asc']],
            ]))
            ->assertOk();

        $this->assertSame(2, $asc->json('recordsFiltered'));
        $this->assertSame('EXTERNO', trim(strip_tags((string) $asc->json('data.0.4'))));
        $this->assertSame('GRUPO', trim(strip_tags((string) $asc->json('data.1.4'))));

        $desc = $this->actingAs($editor)
            ->getJson(route('gestion-humana.reportes-novedades.incapacidades.datatable', [
                'fecha_desde' => '2026-09-01',
                'fecha_hasta' => '2026-09-30',
                'order' => [['column' => 4, 'dir' => 'desc']],
            ]))
            ->assertOk();

        $this->assertSame('GRUPO', trim(strip_tags((string) $desc->json('data.0.4'))));
    }

    /**
     * El alta con cruce exige confirmación: sin `novedad_conflict_ack` no se guarda.
     */
    public function test_store_requires_ack_when_other_sheets_overlap(): void
    {
        $editor = $this->editorUser();

        ReportesNovedadesVacacion::query()->create([
            'document_number' => '5050505050',
            'employee_name' => 'Empleado Incapacidad',
            'novedad' => 'VACACIONES DISF',
            'dias_novedad' => 5,
            'fecha_inicio' => '2026-09-01',
            'fecha_fin' => '2026-09-05',
        ]);

        $this->actingAs($editor)
            ->from(route('gestion-humana.reportes-novedades.incapacidades'))
            ->post(route('gestion-humana.reportes-novedades.incapacidades.store'), $this->payload())
            ->assertSessionHasErrors('novedad_conflict_ack');

        $this->assertDatabaseMissing('reportes_novedades_incapacidades', ['document_number' => '5050505050']);
    }

    /**
     * Con la confirmación marcada el alta se crea y deja rastro del cruce en auditoría.
     */
    public function test_store_with_ack_creates_row_and_audits_the_overlap(): void
    {
        $editor = $this->editorUser();

        ReportesNovedadesVacacion::query()->create([
            'document_number' => '5050505050',
            'employee_name' => 'Empleado Incapacidad',
            'novedad' => 'VACACIONES DISF',
            'dias_novedad' => 5,
            'fecha_inicio' => '2026-09-02',
            'fecha_fin' => '2026-09-04',
        ]);

        $this->actingAs($editor)
            ->post(route('gestion-humana.reportes-novedades.incapacidades.store'), array_merge($this->payload(), [
                'novedad_conflict_ack' => '1',
            ]))
            ->assertRedirect(route('gestion-humana.reportes-novedades.incapacidades'));

        $this->assertDatabaseHas('reportes_novedades_incapacidades', [
            'document_number' => '5050505050',
            'employee_name' => 'Empleado Incapacidad',
        ]);

        $log = AuditLog::query()
            ->where('event_type', 'incapacidades_novedad')
            ->where('action', 'create')
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertTrue($log->metadata['novedad_conflict_approved']);
        $this->assertSame(1, $log->metadata['novedad_conflict_count']);
        $this->assertSame('vacaciones', $log->metadata['novedad_conflicts'][0]['sheet']);
    }

    /**
     * Sin cruce el alta no exige confirmación y no ensucia la auditoría.
     */
    public function test_store_without_overlap_does_not_require_ack(): void
    {
        $editor = $this->editorUser();

        $this->actingAs($editor)
            ->post(route('gestion-humana.reportes-novedades.incapacidades.store'), $this->payload())
            ->assertRedirect(route('gestion-humana.reportes-novedades.incapacidades'));

        $this->assertDatabaseHas('reportes_novedades_incapacidades', [
            'document_number' => '5050505050',
        ]);

        $log = AuditLog::query()
            ->where('event_type', 'incapacidades_novedad')
            ->where('action', 'create')
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertArrayNotHasKey('novedad_conflict_approved', $log->metadata);
    }

    /**
     * Endpoint de chequeo en vivo: devuelve el detalle de las novedades cruzadas.
     */
    public function test_overlap_endpoint_reports_conflicts_for_editors(): void
    {
        $editor = $this->editorUser();

        ReportesNovedadesVacacion::query()->create([
            'document_number' => '5050505050',
            'employee_name' => 'Empleado Incapacidad',
            'novedad' => 'VACACIONES DISF',
            'dias_novedad' => 5,
            'fecha_inicio' => '2026-09-02',
            'fecha_fin' => '2026-09-04',
        ]);

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.reportes-novedades.overlaps', [
                'sheet' => 'incapacidades',
                'document_number' => '5050505050',
                'fecha_inicio' => '2026-09-01',
                'fecha_fin' => '2026-09-03',
            ]))
            ->assertOk()
            ->assertJsonPath('has_conflicts', true)
            ->assertJsonPath('conflicts.0.sheet', 'vacaciones');

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.reportes-novedades.overlaps', [
                'sheet' => 'incapacidades',
                'document_number' => '5050505050',
                'fecha_inicio' => '2026-12-01',
                'fecha_fin' => '2026-12-03',
            ]))
            ->assertOk()
            ->assertJsonPath('has_conflicts', false)
            ->assertJsonCount(0, 'conflicts');
    }

    /**
     * Retiros no es origen válido: ese flujo ya se valida desde Desvinculaciones.
     */
    public function test_overlap_endpoint_rejects_retiros_as_origin(): void
    {
        $editor = $this->editorUser();

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.reportes-novedades.overlaps', [
                'sheet' => 'retiros',
                'document_number' => '5050505050',
                'fecha_inicio' => '2026-09-01',
            ]))
            ->assertForbidden();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'document_number' => '5050505050',
            'employee_name' => 'Empleado Incapacidad',
            'cargo' => 'Guardia',
            'destino' => 'Cliente B',
            'tipo_incapacidad' => 'EG',
            'dias' => 3,
            'fecha_inicio' => '2026-09-01',
            'fecha_fin' => '2026-09-03',
            'fecha_recepcion' => '2026-09-01',
            'extemporanea' => '0',
            'observaciones' => 'Obs',
        ], $overrides);
    }
}
