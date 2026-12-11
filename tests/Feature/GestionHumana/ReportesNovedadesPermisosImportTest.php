<?php

namespace Tests\Feature\GestionHumana;

use App\Models\AuditLog;
use App\Models\ReportesNovedadesIncapacidad;
use App\Models\ReportesNovedadesPermiso;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Carga masiva de la hoja Permisos (MT-GH-04): plantilla, duplicados omitidos
 * y confirmación de cruces con otras hojas.
 */
class ReportesNovedadesPermisosImportTest extends TestCase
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

    public function test_import_template_requires_edit_and_has_config_headers(): void
    {
        $this->actingAs($this->viewerUser())
            ->get(route('gestion-humana.reportes-novedades.permisos.import-template'))
            ->assertForbidden();

        $response = $this->actingAs($this->editorUser())
            ->get(route('gestion-humana.reportes-novedades.permisos.import-template'))
            ->assertOk();

        $path = $this->storeStreamed($response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet();

        $labels = array_values(config('reportes_novedades.permisos_import.columns'));
        $required = config('reportes_novedades.permisos_import.required_columns', []);

        foreach ($labels as $index => $label) {
            $expected = in_array(array_search($label, config('reportes_novedades.permisos_import.columns'), true), $required, true)
                ? $label.' *'
                : $label;

            $this->assertSame($expected, (string) $sheet->getCell([$index + 1, 1])->getValue());
        }

        File::delete($path);
    }

    public function test_import_inserts_rows_in_uppercase_and_reports_duplicates(): void
    {
        $editor = $this->editorUser();

        // Registro previo con la misma cédula, fecha inicio y novedad: debe omitirse.
        ReportesNovedadesPermiso::query()->create([
            'document_number' => '9009009009',
            'employee_name' => 'EXISTENTE',
            'novedad' => 'LUTO',
            'dias_novedad' => 2,
            'fecha_inicio' => '2026-10-05',
            'fecha_fin' => '2026-10-06',
        ]);

        $path = $this->makeImportFile([
            $this->row(['document_number' => '9009009009', 'novedad' => 'LUTO', 'fecha_inicio' => '2026-10-05', 'fecha_fin' => '2026-10-06']),
            $this->row(['document_number' => '1112223334', 'employee_name' => 'ana maría pérez', 'novedad' => 'matrimonio', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-11-04']),
            // Misma cédula, fecha y novedad repetida en el mismo archivo.
            $this->row(['document_number' => '1112223334', 'employee_name' => 'ana maría pérez', 'novedad' => 'MATRIMONIO', 'fecha_inicio' => '2026-11-02', 'fecha_fin' => '2026-11-04']),
        ]);

        $this->actingAs($editor)
            ->post(route('gestion-humana.reportes-novedades.permisos.import'), [
                'import_file' => new UploadedFile($path, 'permisos.xlsx', null, null, true),
            ])
            ->assertRedirect(route('gestion-humana.reportes-novedades.permisos'))
            ->assertSessionHas('import_done', true);

        // Solo se creó la fila nueva; el duplicado de BD y el repetido del archivo se omiten.
        $this->assertSame(1, ReportesNovedadesPermiso::query()->where('document_number', '1112223334')->count());
        $this->assertSame(1, ReportesNovedadesPermiso::query()->where('document_number', '9009009009')->count());

        $row = ReportesNovedadesPermiso::query()->where('document_number', '1112223334')->firstOrFail();
        $this->assertSame('ANA MARÍA PÉREZ', $row->employee_name);
        $this->assertSame('MATRIMONIO', $row->novedad);
        $this->assertSame(3, $row->dias_novedad);
        $this->assertSame('2026-11-02', $row->fecha_inicio?->format('Y-m-d'));

        $result = session('import_result');
        $this->assertSame(1, $result['imported']);
        $this->assertSame(2, $result['duplicates']);
        $this->assertSame(0, $result['failures_count']);

        File::delete($path);
    }

    public function test_import_requires_confirmation_when_rows_overlap_and_then_persists(): void
    {
        $editor = $this->editorUser();

        // La cédula ya tiene una incapacidad que se cruza con el permiso del archivo.
        ReportesNovedadesIncapacidad::query()->create([
            'document_number' => '5556667778',
            'employee_name' => 'Empleado Cruce',
            'tipo_incapacidad' => 'EG',
            'dias' => 3,
            'fecha_inicio' => '2026-12-01',
            'fecha_fin' => '2026-12-03',
        ]);

        $path = $this->makeImportFile([
            $this->row(['document_number' => '5556667778', 'novedad' => 'LUTO', 'fecha_inicio' => '2026-12-02', 'fecha_fin' => '2026-12-02']),
        ]);

        $response = $this->actingAs($editor)
            ->post(route('gestion-humana.reportes-novedades.permisos.import'), [
                'import_file' => new UploadedFile($path, 'permisos.xlsx', null, null, true),
            ])
            ->assertRedirect(route('gestion-humana.reportes-novedades.permisos'))
            ->assertSessionHas('permisos_import_conflicts')
            ->assertSessionHas('permisos_import_token');

        // Sin confirmación no se inserta nada.
        $this->assertSame(0, ReportesNovedadesPermiso::query()->where('document_number', '5556667778')->count());

        $conflicts = session('permisos_import_conflicts');
        $this->assertCount(1, $conflicts);
        $this->assertSame('Incapacidades', $conflicts[0]['conflicts'][0]['sheet_label']);

        $token = session('permisos_import_token');

        // Paso 2: el usuario confirma el cruce y el lote en caché se inserta.
        $this->actingAs($editor)
            ->post(route('gestion-humana.reportes-novedades.permisos.import-confirm'), [
                'token' => $token,
                'novedad_conflict_ack' => '1',
            ])
            ->assertRedirect(route('gestion-humana.reportes-novedades.permisos'))
            ->assertSessionHas('import_done', true);

        $row = ReportesNovedadesPermiso::query()->where('document_number', '5556667778')->firstOrFail();
        $this->assertSame('2026-12-02', $row->fecha_inicio?->format('Y-m-d'));

        // El cruce aprobado queda auditado en el alta del registro.
        $log = AuditLog::query()
            ->where('event_type', 'permisos_novedad')
            ->where('action', 'create')
            ->where('auditable_id', $row->id)
            ->first();

        $this->assertNotNull($log);
        $this->assertTrue((bool) data_get($log->metadata, 'novedad_conflict_approved'));
        $this->assertSame('import', data_get($log->metadata, 'source'));

        // El token no puede reutilizarse.
        $this->actingAs($editor)
            ->post(route('gestion-humana.reportes-novedades.permisos.import-confirm'), [
                'token' => $token,
                'novedad_conflict_ack' => '1',
            ])
            ->assertSessionHas('error');

        $this->assertSame(1, ReportesNovedadesPermiso::query()->where('document_number', '5556667778')->count());

        File::delete($path);
    }

    public function test_import_reports_invalid_rows_without_blocking_the_rest(): void
    {
        $editor = $this->editorUser();

        $path = $this->makeImportFile([
            $this->row(['document_number' => '1234567890', 'novedad' => 'INVENTADA', 'fecha_inicio' => '2026-11-10']),
            $this->row(['document_number' => '', 'novedad' => 'LUTO', 'fecha_inicio' => '2026-11-10']),
            $this->row(['document_number' => '7418529630', 'novedad' => 'SANCIONES', 'fecha_inicio' => '2026-11-12', 'fecha_fin' => '2026-11-13']),
        ]);

        $this->actingAs($editor)
            ->post(route('gestion-humana.reportes-novedades.permisos.import'), [
                'import_file' => new UploadedFile($path, 'permisos.xlsx', null, null, true),
            ])
            ->assertRedirect(route('gestion-humana.reportes-novedades.permisos'));

        $this->assertSame(1, ReportesNovedadesPermiso::query()->count());
        $this->assertDatabaseHas('reportes_novedades_permisos', [
            'document_number' => '7418529630',
            'novedad' => 'SANCIONES',
        ]);

        $result = session('import_result');
        $this->assertSame(1, $result['imported']);
        $this->assertSame(2, $result['failures_count']);

        File::delete($path);
    }

    public function test_view_shows_import_button_and_modal_for_editors(): void
    {
        $this->actingAs($this->editorUser())
            ->get(route('gestion-humana.reportes-novedades.permisos'))
            ->assertOk()
            ->assertSee("open-modal', 'rn-permisos-import'", false)
            ->assertSee(route('gestion-humana.reportes-novedades.permisos.import-template'), false)
            ->assertSee(route('gestion-humana.reportes-novedades.permisos.import'), false);

        // Quien solo consulta no ve la carga masiva.
        $this->actingAs($this->viewerUser())
            ->get(route('gestion-humana.reportes-novedades.permisos'))
            ->assertOk()
            ->assertDontSee("open-modal', 'rn-permisos-import'", false);
    }

    public function test_viewer_cannot_import(): void
    {
        $path = $this->makeImportFile([
            $this->row(['document_number' => '9876543210', 'novedad' => 'LUTO', 'fecha_inicio' => '2026-11-20']),
        ]);

        $this->actingAs($this->viewerUser())
            ->post(route('gestion-humana.reportes-novedades.permisos.import'), [
                'import_file' => new UploadedFile($path, 'permisos.xlsx', null, null, true),
            ])
            ->assertForbidden();

        $this->assertSame(0, ReportesNovedadesPermiso::query()->count());

        File::delete($path);
    }

    private function editorUser(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo('reportes_novedades.permisos.edit');

        return $user;
    }

    private function viewerUser(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo('reportes_novedades.permisos.view');

        return $user;
    }

    /**
     * Fila por defecto del Excel; cada test sobreescribe lo que necesita.
     *
     * @param  array<string, mixed>  $overrides
     * @return list<string|float|null>
     */
    private function row(array $overrides = []): array
    {
        $values = array_merge([
            'document_number' => '1000000001',
            'employee_name' => 'Apellido Nombre',
            'tipo' => 'Operativo',
            'cargo' => 'Vigilante',
            'novedad' => 'LUTO',
            'dias_novedad' => '',
            'fecha_inicio' => '2026-11-02',
            'fecha_fin' => '',
            'marca_gh' => '',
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
        $labels = array_values(config('reportes_novedades.permisos_import.columns'));

        foreach ($labels as $index => $label) {
            $sheet->setCellValue([$index + 1, 1], $label);
        }

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $colIndex => $value) {
                $sheet->setCellValue([$colIndex + 1, $rowIndex + 2], $value);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'rn-permisos-import-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    private function storeStreamed(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rn-permisos-tpl-').'.xlsx';
        file_put_contents($path, $contents);

        return $path;
    }
}
