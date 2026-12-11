<?php

namespace Tests\Feature\Calidad;

use App\Exports\ServicioClienteImportTemplateExport;
use App\Models\CommercialClient;
use App\Models\RequisitionCity;
use App\Models\ServicioClienteCaso;
use App\Models\ServicioClienteCasoAdjunto;
use App\Models\ServicioClienteCategoria;
use App\Models\ServicioClienteFuente;
use App\Models\ServicioClienteProceso;
use App\Models\ServicioClienteResponsable;
use App\Models\ServicioClienteTipologia;
use App\Models\User;
use App\Services\Calidad\ServicioClienteImportService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Carga masiva FO-GI-22: solo altas, catálogos por nombre, eficacia «Cerrado»
 * rechazada (exige evidencia) y reporte de filas con error sin guardarlas.
 */
class ServicioClienteImportTest extends TestCase
{
    use RefreshDatabase;

    private User $editor;

    private RequisitionCity $city;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->editor = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $this->editor->givePermissionTo([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.fo_gi_22.edit',
        ]);

        $this->city = RequisitionCity::query()->create(['name' => 'CALI', 'is_active' => true, 'sort_order' => 1]);

        ServicioClienteCategoria::query()->create([
            'code' => 'SERVICIO',
            'name' => 'SERVICIO',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        ServicioClienteResponsable::query()->create([
            'code' => 'COORDINADOR',
            'name' => 'COORDINADOR DE CALIDAD',
            'is_active' => true,
            'sort_order' => 1,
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

        $keys = array_keys(ServicioClienteImportTemplateExport::columns());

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

        $path = tempnam(sys_get_temp_dir(), 'fogi22').'.xlsx';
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
            'fecha_recepcion' => '2026-11-10',
            'tipo_cliente' => 'Interno',
            'tipologia' => ServicioClienteTipologia::query()->where('code', 'QUEJA')->value('name'),
            'fuente' => ServicioClienteFuente::query()->where('code', 'WHATSAPP')->value('name'),
            'cliente' => '',
            'ciudad' => 'CALI',
            'descripcion' => 'situacion reportada por el cliente',
            'categoria' => 'SERVICIO',
            'correccion' => 'correccion inmediata aplicada',
            'accion_realizar' => 'accion a ejecutar',
            'responsable' => 'COORDINADOR DE CALIDAD',
            'proceso' => '',
            'eficacia' => 'Abierto',
            'fecha_verificacion' => '',
            'observaciones' => '',
        ], $overrides);
    }

    public function test_import_creates_cases_in_uppercase_with_consecutive(): void
    {
        $path = $this->makeFile([$this->baseRow()]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['imported']);
        $this->assertSame(0, $stats['skipped']);

        $caso = ServicioClienteCaso::query()->firstOrFail();
        $this->assertSame(856, $caso->consecutivo);
        $this->assertSame('SJSEGURIDAD', $caso->cliente_nombre);
        $this->assertSame('SITUACION REPORTADA POR EL CLIENTE', $caso->descripcion);
        $this->assertSame('CORRECCION INMEDIATA APLICADA', $caso->correccion);
        $this->assertSame('2026-11-10', $caso->fecha_recepcion->toDateString());
        $this->assertSame($this->editor->id, $caso->created_by);
    }

    public function test_import_respects_consecutivo_from_excel_and_rejects_duplicates(): void
    {
        $path = $this->makeFile([
            $this->baseRow(['consecutivo' => '900']),
            $this->baseRow(['consecutivo' => '901']),
            $this->baseRow(['consecutivo' => '901', 'descripcion' => 'repetido']),
        ]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(2, $stats['imported']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertSame([900, 901], ServicioClienteCaso::query()->orderBy('consecutivo')->pluck('consecutivo')->all());
        $this->assertStringContainsString('ya existe en la base', $stats['errors'][0]);
    }

    public function test_consecutive_does_not_restart_after_deleting_the_last_case(): void
    {
        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload())
            ->assertRedirect();

        $primero = ServicioClienteCaso::query()->firstOrFail();
        $this->assertSame(856, $primero->consecutivo);

        $this->actingAs($this->editor)
            ->delete(route('calidad.servicio-cliente.fo-gi-22.destroy', $primero))
            ->assertRedirect();

        // Borrar el último caso no devuelve el folio: la secuencia sigue avanzando.
        $this->actingAs($this->editor)
            ->post(route('calidad.servicio-cliente.fo-gi-22.store'), $this->payload())
            ->assertRedirect();

        $this->assertSame(857, ServicioClienteCaso::query()->firstOrFail()->consecutivo);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'fecha_recepcion' => '2026-11-10',
            'tipo_cliente' => 'interno',
            'tipologia_id' => ServicioClienteTipologia::query()->where('code', 'QUEJA')->value('id'),
            'fuente_id' => ServicioClienteFuente::query()->where('code', 'WHATSAPP')->value('id'),
            'city_id' => $this->city->id,
            'descripcion' => 'descripcion del caso',
            'categoria_id' => ServicioClienteCategoria::query()->value('id'),
            'correccion' => 'correccion inmediata',
            'accion_realizar' => 'accion a realizar',
            'responsable_id' => ServicioClienteResponsable::query()->value('id'),
            'eficacia' => 'abierto',
        ], $overrides);
    }

    public function test_import_resolves_external_client_by_name(): void
    {
        CommercialClient::query()->create([
            'nit' => '900123',
            'name' => 'ACME LTDA',
            'created_by' => $this->editor->id,
            'updated_by' => $this->editor->id,
        ]);

        $path = $this->makeFile([$this->baseRow([
            'tipo_cliente' => 'Externo',
            'cliente' => 'acme ltda',
        ])]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['imported']);
        $this->assertSame('ACME LTDA', ServicioClienteCaso::query()->firstOrFail()->cliente_nombre);
    }

    public function test_import_allows_closed_case_without_evidence_and_reports_unknown_catalog(): void
    {
        $path = $this->makeFile([
            $this->baseRow(['eficacia' => 'Cerrado', 'fecha_verificacion' => '2026-11-12']),
            $this->baseRow(['tipologia' => 'TIPOLOGÍA INEXISTENTE']),
            $this->baseRow(['descripcion' => 'fila valida']),
        ]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(2, $stats['imported']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertCount(1, $stats['failures']);
        $this->assertSame(2, ServicioClienteCaso::query()->count());
        $this->assertSame(1, ServicioClienteCaso::query()->where('eficacia', 'cerrado')->count());
        $this->assertSame(0, ServicioClienteCasoAdjunto::query()->count());
        $this->assertStringContainsString('Tipología no existe o está inactivo', $stats['errors'][0]);
    }

    public function test_import_stores_observaciones_split_by_pipe_in_uppercase(): void
    {
        $path = $this->makeFile([$this->baseRow([
            'observaciones' => 'primera nota del seguimiento | segunda nota',
        ])]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['imported']);

        $textos = ServicioClienteCaso::query()->firstOrFail()
            ->observaciones()
            ->orderBy('id')
            ->pluck('texto')
            ->all();

        $this->assertSame(['PRIMERA NOTA DEL SEGUIMIENTO', 'SEGUNDA NOTA'], $textos);
    }

    public function test_import_requires_external_client_name(): void
    {
        $path = $this->makeFile([$this->baseRow([
            'tipo_cliente' => 'Externo',
            'cliente' => '',
        ])]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(0, ServicioClienteCaso::query()->count());
    }

    public function test_template_and_import_require_edit_permission(): void
    {
        $viewer = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $viewer->givePermissionTo([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.fo_gi_22.view',
        ]);

        $this->actingAs($viewer)
            ->get(route('calidad.servicio-cliente.fo-gi-22.plantilla'))
            ->assertForbidden();

        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.plantilla'))
            ->assertOk();
    }

    public function test_import_endpoint_reports_result_and_redirects_to_list(): void
    {
        $path = $this->makeFile([$this->baseRow()]);

        try {
            $response = $this->actingAs($this->editor)
                ->post(route('calidad.servicio-cliente.fo-gi-22.import'), [
                    'import_file' => new UploadedFile($path, 'casos.xlsx', null, null, true),
                ]);
        } finally {
            @unlink($path);
        }

        $response->assertRedirect(route('calidad.servicio-cliente.fo-gi-22.index'));
        $this->assertSame(1, ServicioClienteCaso::query()->count());
    }

    public function test_list_shows_consolidado_title_and_masivos_button(): void
    {
        $this->actingAs($this->editor)
            ->get(route('calidad.servicio-cliente.fo-gi-22.index'))
            ->assertOk()
            ->assertSee('CONSOLIDADO DE PETICIONES, QUEJAS, RECLAMOS, SUGERENCIAS Y FELICITACIONES', false)
            ->assertSee('Carga masiva', false)
            ->assertSee('Descargar plantilla', false);
    }

    public function test_proceso_catalog_is_resolved_when_present(): void
    {
        $proceso = ServicioClienteProceso::query()->where('code', 'GESTION_HUMANA')->firstOrFail();

        $path = $this->makeFile([$this->baseRow(['proceso' => $proceso->name])]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['imported']);
        $this->assertSame($proceso->id, (int) ServicioClienteCaso::query()->firstOrFail()->proceso_id);
    }
}
