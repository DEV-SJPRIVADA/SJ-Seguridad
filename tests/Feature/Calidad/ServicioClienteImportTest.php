<?php

namespace Tests\Feature\Calidad;

use App\Exports\ServicioClienteImportTemplateExport;
use App\Models\CommercialClient;
use App\Models\CommercialService;
use App\Models\RequisitionCity;
use App\Models\ServicioClienteCaso;
use App\Models\ServicioClienteCasoAdjunto;
use App\Models\ServicioClienteCategoria;
use App\Models\ServicioClienteFuente;
use App\Models\ServicioClienteProceso;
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
            'servicio_cliente.fo_gi_22.delete',
            'servicio_cliente.fo_gi_22.import',
        ]);

        $this->city = RequisitionCity::query()->create(['name' => 'CALI', 'is_active' => true, 'sort_order' => 1]);

        ServicioClienteCategoria::query()->create([
            'code' => 'SERVICIO',
            'name' => 'SERVICIO',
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
        $this->assertSame('COORDINADOR DE CALIDAD', $caso->responsable);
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
            'responsable' => 'COORDINADOR DE CALIDAD',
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

    /**
     * Carga inicial histórica: el nombre viejo se escribe distinto (tildes,
     * puntos, S.A.S.) y aun así se vincula al cliente de la matriz comercial.
     */
    public function test_import_matches_client_name_tolerating_punctuation_and_legal_suffix(): void
    {
        $client = CommercialClient::query()->create([
            'nit' => '900123',
            'name' => 'COMERCIALIZADORA ANDINA SAS',
            'created_by' => $this->editor->id,
            'updated_by' => $this->editor->id,
        ]);

        $path = $this->makeFile([$this->baseRow([
            'tipo_cliente' => 'Externo',
            'cliente' => 'Comercializadora Andina S.A.S.',
        ])]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['imported']);
        $caso = ServicioClienteCaso::query()->firstOrFail();
        $this->assertSame($client->id, (int) $caso->commercial_client_id);
        $this->assertSame('COMERCIALIZADORA ANDINA SAS', $caso->cliente_nombre);
    }

    /**
     * Con la bandera activa, un cliente que no existe en la matriz entra sin
     * vínculo comercial y conserva el nombre del Excel en el caso.
     */
    public function test_import_allows_unknown_client_without_commercial_link(): void
    {
        config()->set('servicio_cliente.import.cliente_sin_matriz', true);

        $path = $this->makeFile([$this->baseRow([
            'tipo_cliente' => 'Externo',
            'cliente' => 'cliente histórico sin nit',
        ])]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['imported']);
        $this->assertSame(0, $stats['skipped']);

        $caso = ServicioClienteCaso::query()->firstOrFail();
        $this->assertNull($caso->commercial_client_id);
        $this->assertSame('CLIENTE HISTÓRICO SIN NIT', $caso->cliente_nombre);
    }

    /**
     * Con la bandera apagada vuelve el comportamiento estricto: el cliente
     * debe existir en la matriz comercial.
     */
    public function test_import_rejects_unknown_client_when_flag_is_off(): void
    {
        config()->set('servicio_cliente.import.cliente_sin_matriz', false);

        $path = $this->makeFile([$this->baseRow([
            'tipo_cliente' => 'Externo',
            'cliente' => 'CLIENTE INEXISTENTE',
        ])]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertSame(0, ServicioClienteCaso::query()->count());
        $this->assertStringContainsString('no existe en la matriz comercial', $stats['errors'][0]);
        // El reporte apunta a la columna Cliente, no a Tipología.
        $this->assertSame('Cliente', $stats['failures'][0]['identifier_label']);
        $this->assertSame('cliente', $stats['failures'][0]['field']);
    }

    /**
     * Dos clientes que colapsan a la misma clave no se resuelven al azar:
     * la fila se reporta para revisión manual.
     */
    public function test_import_reports_ambiguous_client_instead_of_guessing(): void
    {
        foreach (['ACME SAS', 'ACME S.A.S.'] as $index => $name) {
            CommercialClient::query()->create([
                'nit' => '90012'.$index,
                'name' => $name,
                'created_by' => $this->editor->id,
                'updated_by' => $this->editor->id,
            ]);
        }

        $path = $this->makeFile([$this->baseRow([
            'tipo_cliente' => 'Externo',
            'cliente' => 'ACME S.A.S.',
        ])]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(0, $stats['imported']);
        $this->assertSame(0, ServicioClienteCaso::query()->count());
        $this->assertStringContainsString('más de un cliente', $stats['errors'][0]);
    }

    /**
     * Duplicado del mismo cliente en la matriz: una ficha con servicios activos
     * y otra sin ellos. Gana la activa, que es la que muestra Comercial.
     */
    public function test_import_picks_the_active_client_when_a_duplicate_exists(): void
    {
        $inactivo = CommercialClient::query()->create([
            'nit' => '900111',
            'name' => 'Conjunto Residencial Mixto Cayaru',
            'created_by' => $this->editor->id,
            'updated_by' => $this->editor->id,
        ]);

        $activo = CommercialClient::query()->create([
            'nit' => '900222',
            'name' => 'CONJUNTO RESIDENCIAL MIXTO CAYARÚ',
            'created_by' => $this->editor->id,
            'updated_by' => $this->editor->id,
        ]);

        CommercialService::query()->create([
            'commercial_client_id' => $activo->id,
            'portfolio' => CommercialService::PORTFOLIO_SEG_FISICA,
            'is_active' => true,
        ]);

        $path = $this->makeFile([$this->baseRow([
            'tipo_cliente' => 'Externo',
            'cliente' => 'CONJUNTO RESIDENCIAL MIXTO CAYARU',
        ])]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['imported']);
        $this->assertSame(0, $stats['skipped']);

        $caso = ServicioClienteCaso::query()->firstOrFail();
        $this->assertSame($activo->id, (int) $caso->commercial_client_id);
        $this->assertNotSame($inactivo->id, (int) $caso->commercial_client_id);
    }

    /**
     * Si las dos fichas están activas, el empate persiste y la fila se reporta.
     */
    public function test_import_reports_ambiguity_when_both_duplicates_are_active(): void
    {
        foreach (['900333', '900444'] as $nit) {
            $client = CommercialClient::query()->create([
                'nit' => $nit,
                'name' => 'ACME SAS',
                'created_by' => $this->editor->id,
                'updated_by' => $this->editor->id,
            ]);

            CommercialService::query()->create([
                'commercial_client_id' => $client->id,
                'portfolio' => CommercialService::PORTFOLIO_SEG_FISICA,
                'is_active' => true,
            ]);
        }

        $path = $this->makeFile([$this->baseRow([
            'tipo_cliente' => 'Externo',
            'cliente' => 'ACME S.A.S.',
        ])]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(0, $stats['imported']);
        $this->assertStringContainsString('más de un cliente', $stats['errors'][0]);
    }

    /**
     * El reporte de errores señala el campo real de la fila fallida.
     */
    public function test_import_failure_points_to_the_real_field(): void
    {
        $path = $this->makeFile([$this->baseRow(['fuente' => 'FUENTE INEXISTENTE'])]);

        try {
            $stats = app(ServicioClienteImportService::class)->import($path, $this->editor);
        } finally {
            @unlink($path);
        }

        $this->assertSame(1, $stats['skipped']);
        $this->assertSame('fuente', $stats['failures'][0]['field']);
        $this->assertSame('Fuente', $stats['failures'][0]['identifier_label']);
        $this->assertSame('FUENTE INEXISTENTE', $stats['failures'][0]['identifier']);
    }

    public function test_template_and_import_require_the_import_permission(): void
    {
        $viewer = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $viewer->givePermissionTo([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.fo_gi_22.view',
        ]);

        $this->actingAs($viewer)
            ->get(route('calidad.servicio-cliente.fo-gi-22.plantilla'))
            ->assertForbidden();

        // Editar casos no habilita la carga masiva: es un permiso propio.
        $editorSinImport = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        $editorSinImport->givePermissionTo([
            'view.board.calidad.servicio_cliente',
            'servicio_cliente.fo_gi_22.edit',
        ]);

        $this->actingAs($editorSinImport)
            ->get(route('calidad.servicio-cliente.fo-gi-22.plantilla'))
            ->assertForbidden();

        $path = $this->makeFile([$this->baseRow()]);

        try {
            $this->actingAs($editorSinImport)
                ->post(route('calidad.servicio-cliente.fo-gi-22.import'), [
                    'import_file' => new UploadedFile($path, 'casos.xlsx', null, null, true),
                ])
                ->assertForbidden();
        } finally {
            @unlink($path);
        }

        // El listado no ofrece la carga masiva a quien solo edita (el modal ni siquiera se renderiza).
        $this->actingAs($editorSinImport)
            ->get(route('calidad.servicio-cliente.fo-gi-22.index'))
            ->assertOk()
            ->assertDontSee('fo-gi-22-masivos', false);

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
