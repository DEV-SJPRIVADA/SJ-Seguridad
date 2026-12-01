<?php

namespace Tests\Feature\Calidad;

use App\Exports\MtGi11ImportTemplateExport;
use App\Models\Calidad\MtGi11CargoResponsable;
use App\Models\Calidad\MtGi11Estado;
use App\Models\Calidad\MtGi11Proceso;
use App\Models\Calidad\MtGi11Solicitud;
use App\Models\Calidad\MtGi11TipoDocumento;
use App\Models\Calidad\MtGi11TipoSolicitud;
use App\Models\User;
use App\Services\Calidad\MtGi11ImportService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Import masivo MT-GI-11: resuelve catálogos por nombre, actualiza por id o
 * por llave de negocio (consecutivo + versión + tipo + nombre), permite
 * consecutivos repetidos cuando esa llave cambia, reporta errores por fila y
 * entrega el reporte Excel descargable del resultado.
 */
class MtGi11ImportTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->editor = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $this->editor->givePermissionTo([
            'view.board.calidad.mt_gi_11',
            'mt_gi_11.matriz.view',
            'mt_gi_11.matriz.edit',
        ]);

        MtGi11CargoResponsable::query()->create([
            'code' => 'JEFE',
            'name' => 'JEFE DE PROCESO',
            'is_active' => true,
        ]);
    }

    /**
     * Construye un XLSX con la estructura de la plantilla (claves en fila 1).
     *
     * @param  list<array<string, string>>  $rows
     */
    private function makeFile(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        $keys = array_keys(MtGi11ImportTemplateExport::columns());

        foreach ($keys as $index => $key) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($index + 1).'1', $key);
        }

        $rowNumber = 2;
        foreach ($rows as $row) {
            foreach ($keys as $index => $key) {
                $sheet->setCellValue(
                    Coordinate::stringFromColumnIndex($index + 1).$rowNumber,
                    (string) ($row[$key] ?? ''),
                );
            }
            $rowNumber++;
        }

        $path = tempnam(sys_get_temp_dir(), 'mtgi11').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function baseRow(array $overrides = []): array
    {
        return array_merge([
            'fecha_solicitud' => now()->toDateString(),
            'proceso' => MtGi11Proceso::query()->firstOrFail()->name,
            'consecutivo' => 'MT-GI-11-100',
            'tipo_documento' => MtGi11TipoDocumento::query()->firstOrFail()->name,
            'nombre_documento' => 'documento importado',
            'tipo_solicitud' => MtGi11TipoSolicitud::query()->firstOrFail()->name,
            'codigo_actual' => 'pr-gi-09',
            'version_actual' => '01',
            'justificacion' => 'justificacion de la importacion',
            'responsable_proceso' => 'ana lopez',
            'cargo_responsable' => 'JEFE DE PROCESO',
            'codigo_estandarizacion' => 'pr-gi-09-v2',
            'fecha_estandarizacion' => '',
            'version_actualizada' => '2',
            'estado' => MtGi11Estado::query()->where('code', 'PENDIENTE')->value('name'),
        ], $overrides);
    }

    public function test_import_creates_rows_and_uppercases_text(): void
    {
        $path = $this->makeFile([$this->baseRow()]);

        try {
            $stats = app(MtGi11ImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['imported']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(0, $stats['skipped']);

        $solicitud = MtGi11Solicitud::query()->firstOrFail();
        $this->assertSame('DOCUMENTO IMPORTADO', $solicitud->nombre_documento);
        $this->assertSame('ANA LOPEZ', $solicitud->responsable_proceso);
        $this->assertSame('PR-GI-09', $solicitud->codigo_actual);
        $this->assertSame($this->editor->id, $solicitud->created_by);
    }

    public function test_import_allows_repeated_consecutivo(): void
    {
        $path = $this->makeFile([
            $this->baseRow(['nombre_documento' => 'version uno', 'version_actualizada' => '2']),
            $this->baseRow(['nombre_documento' => 'version dos', 'version_actualizada' => '3']),
        ]);

        try {
            $stats = app(MtGi11ImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(2, $stats['imported']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(0, $stats['skipped']);
        $this->assertSame(2, MtGi11Solicitud::query()->where('consecutivo', 'MT-GI-11-100')->count());
    }

    public function test_import_reports_unknown_catalog_value_without_saving_row(): void
    {
        $path = $this->makeFile([
            $this->baseRow(['proceso' => 'PROCESO QUE NO EXISTE']),
            $this->baseRow(['consecutivo' => 'MT-GI-11-200']),
        ]);

        try {
            $stats = app(MtGi11ImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['imported']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertCount(1, $stats['failures']);
        $this->assertStringContainsString('Proceso no existe en el catálogo', $stats['errors'][0]);

        // Solo se guardó la fila válida.
        $this->assertSame(1, MtGi11Solicitud::query()->count());
        $this->assertSame('MT-GI-11-200', MtGi11Solicitud::query()->firstOrFail()->consecutivo);
    }

    public function test_import_reports_missing_required_justificacion(): void
    {
        $path = $this->makeFile([$this->baseRow(['justificacion' => ''])]);

        try {
            $stats = app(MtGi11ImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertSame(0, MtGi11Solicitud::query()->count());
    }

    public function test_template_download_requires_edit_permission(): void
    {
        $viewer = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $viewer->givePermissionTo(['view.board.calidad.mt_gi_11', 'mt_gi_11.matriz.view']);

        $this->actingAs($viewer)
            ->get(route('calidad.mt-gi-11.matriz.plantilla'))
            ->assertForbidden();

        $this->actingAs($this->editor)
            ->get(route('calidad.mt-gi-11.matriz.plantilla'))
            ->assertOk();

        $this->assertArrayHasKey('id', MtGi11ImportTemplateExport::columns());
    }

    public function test_import_result_modal_offers_excel_report_download(): void
    {
        $path = $this->makeFile([
            $this->baseRow(),
            $this->baseRow(['proceso' => 'PROCESO QUE NO EXISTE', 'consecutivo' => 'MT-GI-11-201']),
        ]);

        try {
            $response = $this->actingAs($this->editor)
                ->post(route('calidad.mt-gi-11.matriz.import'), [
                    'import_file' => new UploadedFile(
                        $path,
                        'mt_gi_11.xlsx',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        null,
                        true,
                    ),
                ]);
        } finally {
            @unlink($path);
        }

        $response->assertRedirect(route('calidad.mt-gi-11.matriz'));
        $response->assertSessionHas('import_result', function (array $result): bool {
            return ($result['imported'] ?? 0) === 1
                && ($result['skipped'] ?? 0) === 1
                && ! empty($result['report_token']);
        });

        $token = (string) session('import_result')['report_token'];

        $this->actingAs($this->editor)
            ->get(route('calidad.mt-gi-11.matriz'))
            ->assertOk()
            ->assertSee('Resultado de carga masiva')
            ->assertSee('title="Descargar reporte (.xlsx)"', false);

        $download = $this->actingAs($this->editor)
            ->get(route('calidad.mt-gi-11.matriz.import-report', $token));

        $download->assertOk();
        $download->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString(
            'reporte_importacion_mt_gi_11',
            (string) $download->headers->get('content-disposition'),
        );
    }

    public function test_successful_import_also_offers_excel_report_download(): void
    {
        $path = $this->makeFile([$this->baseRow()]);

        try {
            $response = $this->actingAs($this->editor)
                ->post(route('calidad.mt-gi-11.matriz.import'), [
                    'import_file' => new UploadedFile(
                        $path,
                        'mt_gi_11.xlsx',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        null,
                        true,
                    ),
                ]);
        } finally {
            @unlink($path);
        }

        $response->assertSessionHas('import_result', function (array $result): bool {
            return ($result['imported'] ?? 0) === 1
                && ($result['skipped'] ?? 0) === 0
                && ! empty($result['report_token']);
        });

        $token = (string) session('import_result')['report_token'];

        $this->actingAs($this->editor)
            ->get(route('calidad.mt-gi-11.matriz.import-report', $token))
            ->assertOk();
    }

    public function test_import_report_download_rejects_other_users_and_viewers(): void
    {
        $path = $this->makeFile([$this->baseRow(['justificacion' => ''])]);

        try {
            $this->actingAs($this->editor)
                ->post(route('calidad.mt-gi-11.matriz.import'), [
                    'import_file' => new UploadedFile(
                        $path,
                        'mt_gi_11.xlsx',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        null,
                        true,
                    ),
                ]);
        } finally {
            @unlink($path);
        }

        $token = (string) session('import_result')['report_token'];
        $this->assertNotSame('', $token);

        $otherEditor = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $otherEditor->givePermissionTo([
            'view.board.calidad.mt_gi_11',
            'mt_gi_11.matriz.view',
            'mt_gi_11.matriz.edit',
        ]);

        $this->actingAs($otherEditor)
            ->get(route('calidad.mt-gi-11.matriz.import-report', $token))
            ->assertForbidden();

        $viewer = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $viewer->givePermissionTo(['view.board.calidad.mt_gi_11', 'mt_gi_11.matriz.view']);

        $this->actingAs($viewer)
            ->get(route('calidad.mt-gi-11.matriz.import-report', $token))
            ->assertForbidden();
    }

    public function test_reimporting_the_same_file_updates_instead_of_duplicating(): void
    {
        $first = $this->makeFile([$this->baseRow()]);
        $second = $this->makeFile([$this->baseRow([
            'justificacion' => 'justificacion corregida en la segunda carga',
            'responsable_proceso' => 'maria gomez',
        ])]);

        try {
            $created = app(MtGi11ImportService::class)->import($first, $this->editor);
            $updated = app(MtGi11ImportService::class)->import($second, $this->editor);
        } finally {
            @unlink($first);
            @unlink($second);
        }

        $this->assertSame(1, $created['imported']);
        $this->assertSame(0, $created['updated']);
        $this->assertSame(0, $updated['imported']);
        $this->assertSame(1, $updated['updated']);
        $this->assertSame(1, MtGi11Solicitud::query()->count());

        $solicitud = MtGi11Solicitud::query()->firstOrFail();
        $this->assertSame('JUSTIFICACION CORREGIDA EN LA SEGUNDA CARGA', $solicitud->justificacion);
        $this->assertSame('MARIA GOMEZ', $solicitud->responsable_proceso);
        $this->assertSame($this->editor->id, $solicitud->created_by);
        $this->assertSame($this->editor->id, $solicitud->updated_by);
    }

    public function test_import_updates_by_id_when_the_user_can_manage_it(): void
    {
        $solicitud = $this->persistSolicitud(['nombre_documento' => 'DOCUMENTO ORIGINAL']);
        $path = $this->makeFile([$this->baseRow([
            'id' => (string) $solicitud->id,
            'nombre_documento' => 'documento por id',
            'consecutivo' => 'MT-GI-11-999',
        ])]);

        try {
            $stats = app(MtGi11ImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(1, $stats['updated']);
        $this->assertSame(1, MtGi11Solicitud::query()->count());

        $solicitud->refresh();
        $this->assertSame('DOCUMENTO POR ID', $solicitud->nombre_documento);
        $this->assertSame('MT-GI-11-999', $solicitud->consecutivo);
    }

    public function test_import_rejects_unknown_id_without_creating(): void
    {
        $path = $this->makeFile([$this->baseRow(['id' => '99999'])]);

        try {
            $stats = app(MtGi11ImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertStringContainsString('No existe una solicitud con ID 99999', $stats['errors'][0]);
        $this->assertSame(0, MtGi11Solicitud::query()->count());
    }

    public function test_import_rejects_id_owned_by_another_user_without_view_all(): void
    {
        $other = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $solicitud = $this->persistSolicitud(['created_by' => $other->id, 'updated_by' => $other->id]);
        $path = $this->makeFile([$this->baseRow(['id' => (string) $solicitud->id])]);

        try {
            $stats = app(MtGi11ImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertStringContainsString('pertenece a otro usuario', $stats['errors'][0]);
        $this->assertSame(1, MtGi11Solicitud::query()->count());
        $this->assertSame('DOCUMENTO IMPORTADO', $solicitud->fresh()->nombre_documento);
    }

    public function test_import_without_id_creates_when_matching_row_belongs_to_someone_else(): void
    {
        $other = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $this->persistSolicitud(['created_by' => $other->id, 'updated_by' => $other->id]);
        $path = $this->makeFile([$this->baseRow(['justificacion' => 'solicitud propia del editor'])]);

        try {
            $stats = app(MtGi11ImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['imported']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(2, MtGi11Solicitud::query()->count());
        $this->assertSame(1, MtGi11Solicitud::query()->where('created_by', $this->editor->id)->count());
    }

    public function test_import_with_view_all_updates_another_users_row_by_business_key(): void
    {
        $calidad = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $calidad->givePermissionTo([
            'view.board.calidad.mt_gi_11',
            'mt_gi_11.matriz.view',
            'mt_gi_11.matriz.edit',
            'mt_gi_11.view_all',
        ]);

        $other = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $solicitud = $this->persistSolicitud(['created_by' => $other->id, 'updated_by' => $other->id]);
        $path = $this->makeFile([$this->baseRow(['justificacion' => 'actualizado por calidad'])]);

        try {
            $stats = app(MtGi11ImportService::class)->import($path, $calidad);
        } finally {
            @unlink($path);
        }

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(1, $stats['updated']);
        $this->assertSame(1, MtGi11Solicitud::query()->count());
        $this->assertSame('ACTUALIZADO POR CALIDAD', $solicitud->fresh()->justificacion);
        $this->assertSame($other->id, $solicitud->fresh()->created_by);
        $this->assertSame($calidad->id, $solicitud->fresh()->updated_by);
    }

    public function test_import_updates_the_most_recent_match_when_several_exist(): void
    {
        $older = $this->persistSolicitud();
        $newer = $this->persistSolicitud();
        $path = $this->makeFile([$this->baseRow(['justificacion' => 'queda en la mas reciente'])]);

        try {
            $stats = app(MtGi11ImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(1, $stats['updated']);
        $this->assertSame(2, MtGi11Solicitud::query()->count());
        $this->assertSame('JUSTIFICACION DE LA IMPORTACION', $older->fresh()->justificacion);
        $this->assertSame('QUEDA EN LA MAS RECIENTE', $newer->fresh()->justificacion);
    }

    public function test_import_keeps_original_fecha_solicitud_when_file_leaves_it_empty(): void
    {
        $originalFecha = now()->subDays(5)->toDateString();
        $solicitud = $this->persistSolicitud(['fecha_solicitud' => $originalFecha]);
        $path = $this->makeFile([$this->baseRow([
            'fecha_solicitud' => '',
            'justificacion' => 'sin cambiar la fecha',
        ])]);

        try {
            $stats = app(MtGi11ImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['updated']);
        $this->assertSame($originalFecha, $solicitud->fresh()->fecha_solicitud?->toDateString());
        $this->assertSame('SIN CAMBIAR LA FECHA', $solicitud->fresh()->justificacion);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function persistSolicitud(array $overrides = []): MtGi11Solicitud
    {
        return MtGi11Solicitud::query()->create(array_merge([
            'fecha_solicitud' => now()->toDateString(),
            'created_by' => $this->editor->id,
            'proceso_id' => MtGi11Proceso::query()->firstOrFail()->id,
            'consecutivo' => 'MT-GI-11-100',
            'tipo_documento_id' => MtGi11TipoDocumento::query()->firstOrFail()->id,
            'nombre_documento' => 'DOCUMENTO IMPORTADO',
            'tipo_solicitud_id' => MtGi11TipoSolicitud::query()->firstOrFail()->id,
            'codigo_actual' => 'PR-GI-09',
            'version_actual' => '01',
            'justificacion' => 'JUSTIFICACION DE LA IMPORTACION',
            'responsable_proceso' => 'ANA LOPEZ',
            'cargo_responsable_id' => MtGi11CargoResponsable::query()->where('code', 'JEFE')->value('id'),
            'codigo_estandarizacion' => 'PR-GI-09-V2',
            'fecha_estandarizacion' => null,
            'version_actualizada' => 2,
            'estado_id' => MtGi11Estado::query()->where('code', 'PENDIENTE')->value('id'),
            'updated_by' => $this->editor->id,
        ], $overrides));
    }
}
