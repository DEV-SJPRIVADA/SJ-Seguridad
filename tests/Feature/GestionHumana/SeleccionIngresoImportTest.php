<?php

namespace Tests\Feature\GestionHumana;

use App\Models\CommercialClient;
use App\Models\RequisitionUniform;
use App\Models\SeleccionIngreso;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SeleccionIngresoImportTest extends TestCase
{
    use RefreshDatabase;

    private CommercialClient $client;

    private RequisitionUniform $uniform;

    private User $responsable;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        PermissionCatalog::sync();

        $this->client = CommercialClient::query()->firstOrCreate(
            ['nit' => '900777001-1'],
            ['name' => 'Cliente Import Test', 'city' => 'Cali'],
        );

        $this->uniform = RequisitionUniform::query()->create([
            'name' => 'Dotación Import Test',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->responsable = $this->editorUser();
    }

    public function test_template_requires_edit_and_has_config_headers(): void
    {
        $viewer = $this->viewerUser();
        $editor = $this->editorUser();

        $this->actingAs($viewer)
            ->get(route('gestion-humana.seleccion.ingresos.import-template'))
            ->assertForbidden();

        $response = $this->actingAs($editor)
            ->get(route('gestion-humana.seleccion.ingresos.import-template'))
            ->assertOk();

        $temp = tempnam(sys_get_temp_dir(), 'si-tpl-').'.xlsx';
        file_put_contents($temp, $response->streamedContent());

        $sheet = IOFactory::load($temp)->getActiveSheet();
        $labels = array_values(config('seleccion.ingreso_import.columns'));

        foreach ($labels as $i => $label) {
            $this->assertSame($label, (string) $sheet->getCell([$i + 1, 1])->getValue());
        }

        if (is_file($temp)) {
            unlink($temp);
        }
    }

    public function test_import_appends_rows_without_touching_existing_records(): void
    {
        $existing = SeleccionIngreso::factory()->create(['document_number' => 'EXISTENTE-1']);

        $path = $this->makeImportFile([
            $this->row(['document_number' => '1111111111', 'full_name' => 'Perez Juan']),
        ]);

        $this->actingAs($this->responsable)
            ->post(route('gestion-humana.seleccion.ingresos.import'), [
                'import_file' => new UploadedFile($path, 'ingresos.xlsx', null, null, true),
                'confirm_import' => '1',
            ])
            ->assertRedirect(route('gestion-humana.seleccion.ingresos'))
            ->assertSessionHas('status');

        // Append: el registro previo sigue intacto y la fila nueva se agrega.
        $this->assertDatabaseHas('seleccion_ingresos', ['id' => $existing->id, 'document_number' => 'EXISTENTE-1']);
        $this->assertDatabaseHas('seleccion_ingresos', [
            'document_number' => '1111111111',
            'full_name' => 'PEREZ JUAN',
            'estado_code' => 'EN_PROCESO',
        ]);
        $this->assertSame(2, SeleccionIngreso::query()->count());
    }

    public function test_import_creates_missing_seleccion_catalogs_from_file(): void
    {
        // Ciudad y cargo inexistentes en catálogo: se crean durante la carga.
        $path = $this->makeImportFile([
            $this->row([
                'document_number' => '2222222222',
                'full_name' => 'Gomez Ana',
                'city' => 'Palmira',
                'position' => 'Supervisor de planta',
                'estado' => 'Contratado',
                'blood_type' => 'A+',
                'jefe_operativo' => 'Jefe Nuevo Import',
            ]),
        ]);

        $this->actingAs($this->responsable)
            ->post(route('gestion-humana.seleccion.ingresos.import'), [
                'import_file' => new UploadedFile($path, 'catalogos.xlsx', null, null, true),
                'confirm_import' => '1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('payroll_catalog_items', ['catalog_type' => 'city', 'name' => 'PALMIRA']);
        $this->assertDatabaseHas('payroll_catalog_items', ['catalog_type' => 'position', 'name' => 'SUPERVISOR DE PLANTA']);
        $this->assertDatabaseHas('payroll_catalog_items', ['catalog_type' => 'jefe_operativo', 'name' => 'JEFE NUEVO IMPORT']);
        $this->assertDatabaseHas('payroll_catalog_items', ['catalog_type' => 'ingreso_estado', 'name' => 'CONTRATADO']);

        $row = SeleccionIngreso::query()->where('document_number', '2222222222')->firstOrFail();
        $this->assertSame('Palmira', mb_convert_case($row->city_name, MB_CASE_TITLE));
        $this->assertSame('CONTRATADO', $row->estado_code);
        $this->assertNotNull($row->commercial_client_id);
        $this->assertNotNull($row->requisition_uniform_id);
    }

    public function test_import_rejects_unknown_client_without_inserting_that_row(): void
    {
        $path = $this->makeImportFile([
            $this->row([
                'document_number' => '3333333333',
                'full_name' => 'Lopez Luis',
                'estado' => 'Contratado',
                'client' => 'Cliente Que No Existe SAS',
            ]),
            $this->row(['document_number' => '4444444444', 'full_name' => 'Rojas Marta']),
        ]);

        $this->actingAs($this->responsable)
            ->post(route('gestion-humana.seleccion.ingresos.import'), [
                'import_file' => new UploadedFile($path, 'cliente-desconocido.xlsx', null, null, true),
                'confirm_import' => '1',
            ])
            ->assertSessionHas('import_result');

        // Fila con cliente inválido rechazada; la válida sí se inserta.
        $this->assertDatabaseMissing('seleccion_ingresos', ['document_number' => '3333333333']);
        $this->assertDatabaseHas('seleccion_ingresos', ['document_number' => '4444444444']);
    }

    public function test_import_requires_hiring_fields_when_estado_is_contratado(): void
    {
        $path = $this->makeImportFile([
            $this->row([
                'document_number' => '5555555555',
                'full_name' => 'Diaz Sofia',
                'estado' => 'Contratado',
                'client' => '',
                'uniform' => '',
            ]),
        ]);

        $this->actingAs($this->responsable)
            ->post(route('gestion-humana.seleccion.ingresos.import'), [
                'import_file' => new UploadedFile($path, 'sin-contratacion.xlsx', null, null, true),
                'confirm_import' => '1',
            ]);

        $this->assertDatabaseMissing('seleccion_ingresos', ['document_number' => '5555555555']);
        $this->assertSame(0, SeleccionIngreso::query()->count());
    }

    public function test_import_accepts_export_style_headers_without_accents(): void
    {
        // El export usa CEDULA/APELLIDOS Y NOMBRE; la plantilla CÉDULA/APELLIDOS Y NOMBRE.
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $headers = [
            'CEDULA', 'APELLIDOS Y NOMBRE', 'CORREO', 'TELEFONO', 'CIUDAD', 'CARGO', 'CLIENTE',
            'TALLA CAMISA', 'TALLA PANTALON', 'TALLA ZAPATOS', 'TIPO DOTACION', 'FECHA DE INGRESO',
            'FECHA DE ASISTENCIA', 'ESTADO', 'RH', 'CÉDULA REEMPLAZO', 'REEMPLAZA A', 'RESPONSABLE',
            'REFERIDO', 'JEFE OPERATIVO', 'OBSERVACIONES',
        ];

        foreach ($headers as $i => $label) {
            $sheet->setCellValue([$i + 1, 1], $label);
        }

        $values = array_values($this->row(['document_number' => '6666666666', 'full_name' => 'Torres Pedro']));
        foreach ($values as $i => $value) {
            $sheet->setCellValue([$i + 1, 2], $value);
        }

        $path = tempnam(sys_get_temp_dir(), 'si-export-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $this->actingAs($this->responsable)
            ->post(route('gestion-humana.seleccion.ingresos.import'), [
                'import_file' => new UploadedFile($path, 'export-style.xlsx', null, null, true),
                'confirm_import' => '1',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('seleccion_ingresos', ['document_number' => '6666666666']);
    }

    public function test_import_reports_rows_with_error_and_downloads_report(): void
    {
        $path = $this->makeImportFile([
            $this->row(['document_number' => '8888888888', 'full_name' => 'Falla Uno']),
            $this->row([
                'document_number' => '9999999999',
                'full_name' => 'Falla Dos',
                'estado' => 'Contratado',
                'uniform' => 'Dotación inexistente',
            ]),
        ]);

        $response = $this->actingAs($this->responsable)
            ->post(route('gestion-humana.seleccion.ingresos.import'), [
                'import_file' => new UploadedFile($path, 'con-errores.xlsx', null, null, true),
                'confirm_import' => '1',
            ])
            ->assertSessionHas('import_done', true);

        $token = session('import_result')['report_token'] ?? null;
        $this->assertNotNull($token);

        // La fila válida se inserta y la inválida queda solo en el reporte.
        $this->assertDatabaseHas('seleccion_ingresos', ['document_number' => '8888888888']);
        $this->assertDatabaseMissing('seleccion_ingresos', ['document_number' => '9999999999']);

        $this->actingAs($this->responsable)
            ->get(route('gestion-humana.seleccion.ingresos.import-report', ['token' => $token]))
            ->assertOk();
    }

    public function test_import_report_requires_edit_permission(): void
    {
        $this->actingAs($this->viewerUser())
            ->get(route('gestion-humana.seleccion.ingresos.import-report', ['token' => 'cualquiera']))
            ->assertForbidden();
    }

    public function test_import_requires_edit_permission(): void
    {
        $path = $this->makeImportFile([
            $this->row(['document_number' => '7777777777', 'full_name' => 'Vega Ivan']),
        ]);

        $this->actingAs($this->viewerUser())
            ->post(route('gestion-humana.seleccion.ingresos.import'), [
                'import_file' => new UploadedFile($path, 'blocked.xlsx', null, null, true),
                'confirm_import' => '1',
            ])
            ->assertForbidden();

        $this->assertSame(0, SeleccionIngreso::query()->count());
    }

    public function test_import_rejects_file_without_required_headers(): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue([1, 1], 'ALGO');
        $sheet->setCellValue([2, 1], 'OTRA COSA');

        $path = tempnam(sys_get_temp_dir(), 'si-mal-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $this->actingAs($this->responsable)
            ->from(route('gestion-humana.seleccion.ingresos'))
            ->post(route('gestion-humana.seleccion.ingresos.import'), [
                'import_file' => new UploadedFile($path, 'sin-columnas.xlsx', null, null, true),
                'confirm_import' => '1',
            ])
            ->assertSessionHasErrors('import_file');

        $this->assertSame(0, SeleccionIngreso::query()->count());
    }

    public function test_ingresos_page_shows_import_for_editor_and_hides_for_viewer(): void
    {
        $this->actingAs($this->viewerUser())
            ->get(route('gestion-humana.seleccion.ingresos'))
            ->assertOk()
            ->assertDontSee('seleccion-ingreso-import', false)
            ->assertDontSee('Carga masiva de ingresos', false);

        $this->actingAs($this->editorUser())
            ->get(route('gestion-humana.seleccion.ingresos'))
            ->assertOk()
            ->assertSee('seleccion-ingreso-import', false)
            ->assertSee("\$dispatch('open-modal', 'seleccion-ingreso-import')", false)
            ->assertSee(route('gestion-humana.seleccion.ingresos.import-template'), false);
    }

    /**
     * Fila válida por defecto; cada test sobreescribe las columnas que necesita.
     *
     * @param  array<string, mixed>  $overrides
     * @return list<string|float|null>
     */
    private function row(array $overrides = []): array
    {
        $values = array_merge([
            'document_number' => '1000000000',
            'full_name' => 'Apellido Nombre',
            'email' => 'persona@example.com',
            'phone' => '3001234567',
            'city' => 'Cali',
            'position' => 'Vigilante',
            'client' => $this->client->name,
            'shirt_size' => 'M',
            'pants_size' => '32',
            'shoes_size' => '40',
            'uniform' => $this->uniform->name,
            'fecha_ingreso' => '2026-11-02',
            'fecha_asistencia' => '2026-11-04',
            'estado' => 'EN PROCESO',
            'blood_type' => 'O+',
            'reemplaza_cedula' => '',
            'reemplaza_a' => '',
            'responsable' => $this->responsable->name,
            'referido' => '',
            'jefe_operativo' => '',
            'observaciones' => 'Carga de prueba',
        ], $overrides);

        return array_values($values);
    }

    /**
     * @param  list<list<string|float|null>>  $rows
     */
    private function makeImportFile(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $labels = array_values(config('seleccion.ingreso_import.columns'));

        foreach ($labels as $i => $label) {
            $sheet->setCellValue([$i + 1, 1], $label);
        }

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $colIndex => $value) {
                $sheet->setCellValue([$colIndex + 1, $rowIndex + 2], $value);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'si-import-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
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
}
