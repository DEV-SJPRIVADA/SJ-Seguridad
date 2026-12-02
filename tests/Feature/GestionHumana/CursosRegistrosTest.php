<?php

namespace Tests\Feature\GestionHumana;

use App\Models\CursoEscuela;
use App\Models\CursoTipo;
use App\Models\EmployeeCurso;
use App\Models\EmployeeFichaProfile;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CursosRegistrosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        PermissionCatalog::sync();
        Carbon::setTestNow(Carbon::parse('2026-09-15'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_vigencia_threshold_and_labels(): void
    {
        // umbral ACTUALIZAR = 2026-09-15 - 335 = 2025-10-15
        // umbral VENCIDO = 2026-09-15 - 1 año = 2025-09-15
        $this->assertSame('2025-10-15', EmployeeCurso::vigenciaThreshold()->toDateString());
        $this->assertSame('2025-09-15', EmployeeCurso::vencidoThreshold()->toDateString());

        $vigente = EmployeeCurso::factory()->make([
            'fecha_expedicion' => '2025-10-15',
        ]);
        $actualizar = EmployeeCurso::factory()->make([
            'fecha_expedicion' => '2025-10-14',
        ]);
        $actualizarInicio = EmployeeCurso::factory()->make([
            'fecha_expedicion' => '2025-09-16',
        ]);
        $vencido = EmployeeCurso::factory()->make([
            'fecha_expedicion' => '2025-09-15',
        ]);

        $this->assertSame('VIGENTE', $vigente->computeVigencia());
        $this->assertSame('ACTUALIZAR', $actualizar->computeVigencia());
        $this->assertSame('ACTUALIZAR', $actualizarInicio->computeVigencia());
        $this->assertSame('VENCIDO', $vencido->computeVigencia());
    }

    public function test_lookup_returns_ficha_name(): void
    {
        EmployeeFichaProfile::query()->create([
            'document_number' => '1098765432',
            'full_name' => 'Ana Prueba',
        ]);

        $editor = $this->editorUser();

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.cursos.registros.lookup', ['cedula' => '1098765432']))
            ->assertOk()
            ->assertJson([
                'found' => true,
                'full_name' => 'Ana Prueba',
            ]);
    }

    public function test_store_update_and_unique_constraint(): void
    {
        $editor = $this->editorUser();
        $tipo = CursoTipo::factory()->create(['tipo_curso' => 'ALTURAS']);
        $escuela = CursoEscuela::factory()->create([
            'codigo' => '015',
            'nit' => '8050262894',
            'nombre' => 'SNIPER',
        ]);

        $this->actingAs($editor)
            ->post(route('gestion-humana.cursos.registros.store'), [
                'document_number' => '111',
                'full_name' => 'Juan Perez',
                'curso_tipo_id' => $tipo->id,
                'curso_escuela_id' => $escuela->id,
                'fecha_expedicion' => '2026-01-01',
                'numero_curso' => 'NC-1',
                'estado' => 'SOLICITADO',
                'observaciones' => 'ok',
            ])
            ->assertRedirect(route('gestion-humana.cursos.registros'));

        $this->assertDatabaseHas('employee_cursos', [
            'document_number' => '111',
            'numero_curso' => 'NC-1',
            'full_name' => 'Juan Perez',
            'curso_escuela_id' => $escuela->id,
            'escuela_codigo' => '015',
            'escuela_nit' => '8050262894',
            'escuela_nombre' => 'SNIPER',
        ]);

        Storage::fake('local');
        $file = UploadedFile::fake()->create('alta.pdf', 50, 'application/pdf');

        $this->actingAs($editor)
            ->post(route('gestion-humana.cursos.registros.store'), [
                'document_number' => '222',
                'full_name' => 'Con Documento',
                'curso_tipo_id' => $tipo->id,
                'curso_escuela_id' => $escuela->id,
                'fecha_expedicion' => '2026-01-01',
                'numero_curso' => 'NC-DOC',
                'estado' => 'ACTUALIZADO',
                'document' => $file,
            ])
            ->assertRedirect(route('gestion-humana.cursos.registros'));

        $withDoc = EmployeeCurso::query()
            ->where('document_number', '222')
            ->where('numero_curso', 'NC-DOC')
            ->firstOrFail();

        $this->assertTrue($withDoc->hasDocument());
        Storage::disk('local')->assertExists($withDoc->document_path);

        $this->actingAs($editor)
            ->from(route('gestion-humana.cursos.registros'))
            ->post(route('gestion-humana.cursos.registros.store'), [
                'document_number' => '111',
                'full_name' => 'Juan Perez',
                'curso_tipo_id' => $tipo->id,
                'curso_escuela_id' => $escuela->id,
                'fecha_expedicion' => '2026-02-01',
                'numero_curso' => 'NC-1',
                'estado' => 'SOLICITADO',
            ])
            ->assertRedirect(route('gestion-humana.cursos.registros'))
            ->assertSessionHasErrors('numero_curso');

        $curso = EmployeeCurso::query()->firstOrFail();

        $otraEscuela = CursoEscuela::factory()->create([
            'codigo' => '411',
            'nit' => '8300211325',
            'nombre' => 'ESC. COLOMBIANA',
        ]);

        $this->actingAs($editor)
            ->patch(route('gestion-humana.cursos.registros.update', $curso), [
                'document_number' => '111',
                'full_name' => 'Juan Perez Actualizado',
                'curso_tipo_id' => $tipo->id,
                'curso_escuela_id' => $otraEscuela->id,
                'fecha_expedicion' => '2026-03-01',
                'numero_curso' => 'NC-1',
                'estado' => 'ACTUALIZADO',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('employee_cursos', [
            'id' => $curso->id,
            'full_name' => 'Juan Perez Actualizado',
            'estado' => 'ACTUALIZADO',
            'curso_escuela_id' => $otraEscuela->id,
            'escuela_codigo' => '411',
            'escuela_nit' => '8300211325',
            'escuela_nombre' => 'ESC. COLOMBIANA',
        ]);
    }

    public function test_store_requires_active_escuela(): void
    {
        $editor = $this->editorUser();
        $tipo = CursoTipo::factory()->create();

        $this->actingAs($editor)
            ->from(route('gestion-humana.cursos.registros'))
            ->post(route('gestion-humana.cursos.registros.store'), [
                'document_number' => '333',
                'full_name' => 'Sin Escuela',
                'curso_tipo_id' => $tipo->id,
                'fecha_expedicion' => '2026-01-01',
                'numero_curso' => 'NC-NO-ESC',
                'estado' => 'ACTUALIZADO',
            ])
            ->assertRedirect(route('gestion-humana.cursos.registros'))
            ->assertSessionHasErrors('curso_escuela_id');
    }

    public function test_document_upload_download_and_destroy_with_record(): void
    {
        Storage::fake('local');

        $editor = $this->editorUser();
        $viewer = $this->viewerUser();
        $curso = EmployeeCurso::factory()->create();

        $file = UploadedFile::fake()->create('curso.pdf', 100, 'application/pdf');

        $this->actingAs($viewer)
            ->post(route('gestion-humana.cursos.registros.document.upload', $curso), [
                'document' => $file,
            ])
            ->assertForbidden();

        $this->actingAs($editor)
            ->post(route('gestion-humana.cursos.registros.document.upload', $curso), [
                'document' => $file,
            ])
            ->assertRedirect(route('gestion-humana.cursos.registros'));

        $curso->refresh();
        $this->assertTrue($curso->hasDocument());
        Storage::disk('local')->assertExists($curso->document_path);

        $this->actingAs($viewer)
            ->get(route('gestion-humana.cursos.registros.document.download', $curso))
            ->assertOk();

        $path = $curso->document_path;

        $this->actingAs($editor)
            ->delete(route('gestion-humana.cursos.registros.destroy', $curso))
            ->assertRedirect(route('gestion-humana.cursos.registros'));

        $this->assertDatabaseMissing('employee_cursos', ['id' => $curso->id]);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_viewer_can_export_but_not_mutate(): void
    {
        $viewer = $this->viewerUser();
        $this->createCursoWithActiveFicha([
            'fecha_expedicion' => '2026-01-01',
        ]);

        $this->actingAs($viewer)
            ->get(route('gestion-humana.cursos.registros.export'))
            ->assertOk();

        $this->actingAs($viewer)
            ->post(route('gestion-humana.cursos.registros.store'), [
                'document_number' => '999',
                'full_name' => 'X',
                'curso_tipo_id' => CursoTipo::factory()->create()->id,
                'fecha_expedicion' => '2026-01-01',
                'numero_curso' => 'Z-1',
            ])
            ->assertForbidden();
    }

    public function test_export_respects_filters(): void
    {
        $viewer = $this->viewerUser();
        $tipoA = CursoTipo::factory()->create(['tipo_curso' => 'ALTURAS']);
        $tipoB = CursoTipo::factory()->create(['tipo_curso' => 'PRIMEROS AUXILIOS']);

        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipoA->id,
            'document_number' => '111',
            'full_name' => 'Ana Filtrada',
            'numero_curso' => 'EXP-A',
            'fecha_expedicion' => '2026-01-01',
        ]);
        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipoB->id,
            'document_number' => '222',
            'full_name' => 'Bruno Otro',
            'numero_curso' => 'EXP-B',
            'fecha_expedicion' => '2026-01-01',
        ]);

        $response = $this->actingAs($viewer)
            ->get(route('gestion-humana.cursos.registros.export', [
                'document_number' => '111',
                'curso_tipo_id' => $tipoA->id,
            ]))
            ->assertOk();

        $temp = tempnam(sys_get_temp_dir(), 'cursos-export-');
        file_put_contents($temp, $response->streamedContent());

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($temp));
        $sharedStrings = (string) $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();

        if (is_file($temp)) {
            unlink($temp);
        }

        $this->assertStringContainsString('Ana Filtrada', $sharedStrings);
        $this->assertStringNotContainsString('Bruno Otro', $sharedStrings);
    }

    public function test_multi_cedula_filter_export_is_exact(): void
    {
        $viewer = $this->viewerUser();
        $tipo = CursoTipo::factory()->create(['tipo_curso' => 'ALTURAS']);

        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => '9101',
            'full_name' => 'Curso Multi Uno',
            'numero_curso' => 'MC-1',
            'fecha_expedicion' => '2026-01-01',
        ]);
        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => '9102',
            'full_name' => 'Curso Multi Dos',
            'numero_curso' => 'MC-2',
            'fecha_expedicion' => '2026-01-01',
        ]);
        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => '9103',
            'full_name' => 'Curso Multi Tres',
            'numero_curso' => 'MC-3',
            'fecha_expedicion' => '2026-01-01',
        ]);

        $this->actingAs($viewer)
            ->get(route('gestion-humana.cursos.registros', [
                'document_numbers' => '9101,9102',
            ]))
            ->assertOk()
            ->assertSee('Filtrar varias cédulas', false);

        $response = $this->actingAs($viewer)
            ->get(route('gestion-humana.cursos.registros.export', [
                'document_numbers' => '9101,9102',
            ]))
            ->assertOk();

        $temp = tempnam(sys_get_temp_dir(), 'cursos-multi-');
        file_put_contents($temp, $response->streamedContent());

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($temp));
        $sharedStrings = (string) $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();

        if (is_file($temp)) {
            unlink($temp);
        }

        $this->assertStringContainsString('Curso Multi Uno', $sharedStrings);
        $this->assertStringContainsString('Curso Multi Dos', $sharedStrings);
        $this->assertStringNotContainsString('Curso Multi Tres', $sharedStrings);
    }

    public function test_registros_page_includes_datatable_and_export_icon(): void
    {
        $viewer = $this->viewerUser();

        $this->actingAs($viewer)
            ->get(route('gestion-humana.cursos.registros', [
                'document_number' => '123',
                'solo_actualizar' => 1,
            ]))
            ->assertOk()
            ->assertViewHas('datatableUrl')
            ->assertSee('js-cursos-registros-datatable', false)
            ->assertSee('data-dt-body-scroll="true"', false)
            ->assertSee('document_number=123', false)
            ->assertSee('solo_actualizar=1', false)
            ->assertSee(route('gestion-humana.cursos.registros.export'), false);
    }

    public function test_datatable_marks_duplicate_cedulas_in_red(): void
    {
        $viewer = $this->viewerUser();
        $tipo = CursoTipo::factory()->create();

        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'DUP-CED',
            'full_name' => 'Persona Duplicada',
            'fecha_expedicion' => '2026-01-01',
            'numero_curso' => 'DUP-1',
        ]);
        EmployeeCurso::factory()->create([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'DUP-CED',
            'full_name' => 'Persona Duplicada',
            'fecha_expedicion' => '2026-02-01',
            'numero_curso' => 'DUP-2',
        ]);
        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'UNIQ-CED',
            'full_name' => 'Persona Unica',
            'fecha_expedicion' => '2026-01-01',
            'numero_curso' => 'UNIQ-1',
        ]);

        $response = $this->actingAs($viewer)
            ->getJson(route('gestion-humana.cursos.registros.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 25,
            ]));

        $response->assertOk();

        $rows = collect($response->json('data'));
        $dupRows = $rows->filter(fn (array $row): bool => str_contains(implode(' ', $row), 'DUP-CED'));
        $uniqRows = $rows->filter(fn (array $row): bool => str_contains(implode(' ', $row), 'UNIQ-CED'));

        $this->assertGreaterThanOrEqual(2, $dupRows->count());
        $this->assertSame(1, $uniqRows->count());

        foreach ($dupRows as $row) {
            $this->assertStringContainsString('gh-cedula-duplicate', implode('', $row));
        }

        foreach ($uniqRows as $row) {
            $this->assertStringNotContainsString('gh-cedula-duplicate', implode('', $row));
        }
    }

    public function test_filter_solo_actualizar(): void
    {
        $viewer = $this->viewerUser();
        $tipo = CursoTipo::factory()->create();

        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'A1',
            'fecha_expedicion' => '2025-10-14',
            'numero_curso' => 'OLD-1',
        ]);
        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'B1',
            'fecha_expedicion' => '2025-10-15',
            'numero_curso' => 'NEW-1',
        ]);

        $response = $this->actingAs($viewer)
            ->getJson(route('gestion-humana.cursos.registros.datatable', [
                'solo_actualizar' => 1,
                'draw' => 1,
                'start' => 0,
                'length' => 25,
            ]));

        $response->assertOk()
            ->assertJsonPath('recordsFiltered', 1);

        $rowText = collect($response->json('data'))
            ->map(fn (array $row): string => implode(' ', $row))
            ->implode(' ');

        $this->assertStringContainsString('A1', $rowText);
        $this->assertStringNotContainsString('B1', $rowText);
    }

    public function test_filter_sin_documento_and_solo_activos_ficha(): void
    {
        $viewer = $this->viewerUser();
        $tipo = CursoTipo::factory()->create();

        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'DOC-OK',
            'fecha_expedicion' => '2026-01-01',
            'numero_curso' => 'DOC-OK-1',
            'document_path' => 'employee-cursos/ok.pdf',
            'document_original_name' => 'ok.pdf',
        ]);
        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'DOC-NO',
            'fecha_expedicion' => '2026-01-01',
            'numero_curso' => 'DOC-NO-1',
            'document_path' => null,
        ]);

        $desvinculado = EmployeeCurso::factory()->create([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'DOC-DES',
            'fecha_expedicion' => '2026-01-01',
            'numero_curso' => 'DOC-DES-1',
            'document_path' => null,
        ]);
        EmployeeFichaProfile::query()->create([
            'document_number' => $desvinculado->document_number,
            'full_name' => $desvinculado->full_name,
            'employment_status' => EmployeeFichaProfile::STATUS_DESVINCULADO,
        ]);

        $sinDoc = $this->actingAs($viewer)
            ->getJson(route('gestion-humana.cursos.registros.datatable', [
                'sin_documento' => 1,
                'solo_activos_ficha' => 1,
                'draw' => 1,
                'start' => 0,
                'length' => 25,
            ]))
            ->assertOk();

        $this->assertSame(1, $sinDoc->json('recordsFiltered'));
        $rowText = collect($sinDoc->json('data'))
            ->map(fn (array $row): string => implode(' ', $row))
            ->implode(' ');
        $this->assertStringContainsString('DOC-NO', $rowText);
        $this->assertStringNotContainsString('DOC-OK', $rowText);
        $this->assertStringNotContainsString('DOC-DES', $rowText);

        $this->actingAs($viewer)
            ->get(route('gestion-humana.cursos.registros', [
                'sin_documento' => 1,
                'solo_activos_ficha' => 1,
                'vigencia' => 'VIGENTE',
            ]))
            ->assertOk()
            ->assertSee('Sin documento', false)
            ->assertSee('Solo activos Ficha', false)
            ->assertSee('sin_documento=1', false);
    }

    public function test_datatable_includes_sin_perfil_and_filters_en_perfil(): void
    {
        $viewer = $this->viewerUser();
        $tipo = CursoTipo::factory()->create();

        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'ACT-1',
            'full_name' => 'Activo Listado',
            'fecha_expedicion' => '2026-01-01',
            'numero_curso' => 'ACT-NC',
        ]);

        EmployeeCurso::factory()->create([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'SIN-1',
            'full_name' => 'Sin Perfil Listado',
            'fecha_expedicion' => '2026-01-01',
            'numero_curso' => 'SIN-NC',
            'employee_ficha_profile_id' => null,
        ]);

        // Por defecto: solo activos en Ficha (excluye sin perfil).
        $defaultActivos = $this->actingAs($viewer)
            ->getJson(route('gestion-humana.cursos.registros.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 25,
            ]))
            ->assertOk();

        $this->assertSame(1, $defaultActivos->json('recordsFiltered'));
        $defaultText = collect($defaultActivos->json('data'))
            ->map(fn (array $row): string => implode(' ', $row))
            ->implode(' ');
        $this->assertStringContainsString('Activo Listado', $defaultText);
        $this->assertStringNotContainsString('Sin Perfil Listado', $defaultText);

        // Opt-out explícito: ver todos (incl. sin perfil).
        $all = $this->actingAs($viewer)
            ->getJson(route('gestion-humana.cursos.registros.datatable', [
                'solo_activos_ficha' => 0,
                'draw' => 1,
                'start' => 0,
                'length' => 25,
            ]))
            ->assertOk();

        $this->assertSame(2, $all->json('recordsFiltered'));
        $allText = collect($all->json('data'))
            ->map(fn (array $row): string => implode(' ', $row))
            ->implode(' ');
        $this->assertStringContainsString('Activo Listado', $allText);
        $this->assertStringContainsString('Sin Perfil Listado', $allText);

        $sinPerfil = $this->actingAs($viewer)
            ->getJson(route('gestion-humana.cursos.registros.datatable', [
                'solo_activos_ficha' => 0,
                'en_perfil' => '0',
                'draw' => 1,
                'start' => 0,
                'length' => 25,
            ]))
            ->assertOk();

        $this->assertSame(1, $sinPerfil->json('recordsFiltered'));
        $sinText = collect($sinPerfil->json('data'))
            ->map(fn (array $row): string => implode(' ', $row))
            ->implode(' ');
        $this->assertStringContainsString('Sin Perfil Listado', $sinText);
        $this->assertStringContainsString('No', $sinText);
        $this->assertStringNotContainsString('Activo Listado', $sinText);

        $this->actingAs($viewer)
            ->get(route('gestion-humana.cursos.registros'))
            ->assertOk()
            ->assertSee('En perfil', false)
            ->assertSee('Sin perfil', false)
            ->assertSee('Solo ACTUALIZAR', false)
            ->assertSee('Solo activos Ficha', false)
            ->assertSee('name="solo_activos_ficha"', false)
            ->assertSee('value="1"', false)
            ->assertSee('EN PERFIL', false);
    }

    public function test_cargo_de_ficha_aparece_en_listado_filtro_busqueda_y_export(): void
    {
        $viewer = $this->viewerUser();
        $tipo = CursoTipo::factory()->create(['tipo_curso' => 'ALTURAS']);

        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'CARGO-1',
            'full_name' => 'Guarda Con Cargo',
            'numero_curso' => 'CG-1',
            'fecha_expedicion' => '2026-01-01',
        ], 'GUARDA');

        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'document_number' => 'CARGO-2',
            'full_name' => 'Supervisor Con Cargo',
            'numero_curso' => 'CG-2',
            'fecha_expedicion' => '2026-01-01',
        ], 'SUPERVISOR');

        // La columna CARGO viene intercalada entre nombre y tipo de curso.
        $datatable = $this->actingAs($viewer)
            ->getJson(route('gestion-humana.cursos.registros.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 25,
                'cargo' => 'GUARDA',
            ]))
            ->assertOk();

        $this->assertSame(1, $datatable->json('recordsFiltered'));
        $row = collect($datatable->json('data'))->first();
        $this->assertStringContainsString('Guarda Con Cargo', (string) ($row[1] ?? ''));
        $this->assertSame('GUARDA', $row[2] ?? null);
        $this->assertSame('ALTURAS', $row[3] ?? null);

        // Orden por CARGO (columna 2 con permiso de edición: cédula, nombre, cargo…).
        $ordered = $this->actingAs($viewer)
            ->getJson(route('gestion-humana.cursos.registros.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 25,
                'order' => [['column' => 2, 'dir' => 'asc']],
            ]))
            ->assertOk();

        $orderedCargos = collect($ordered->json('data'))->map(fn (array $row): string => (string) ($row[2] ?? ''))->all();
        $this->assertSame(['GUARDA', 'SUPERVISOR'], $orderedCargos);

        // Buscador global también encuentra por cargo.
        $search = $this->actingAs($viewer)
            ->getJson(route('gestion-humana.cursos.registros.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 25,
                'search' => ['value' => 'SUPERVISOR'],
            ]))
            ->assertOk();

        $this->assertSame(1, $search->json('recordsFiltered'));
        $this->assertStringContainsString(
            'Supervisor Con Cargo',
            implode(' ', (array) collect($search->json('data'))->first()),
        );

        // El filtro queda disponible en la vista.
        $this->actingAs($viewer)
            ->get(route('gestion-humana.cursos.registros'))
            ->assertOk()
            ->assertSee('CARGO', false)
            ->assertSee('name="cargo"', false)
            ->assertSee('GUARDA', false);

        // Export respeta el filtro y trae la columna CARGO.
        $response = $this->actingAs($viewer)
            ->get(route('gestion-humana.cursos.registros.export', ['cargo' => 'GUARDA']))
            ->assertOk();

        $temp = tempnam(sys_get_temp_dir(), 'cursos-cargo-');
        file_put_contents($temp, $response->streamedContent());

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($temp));
        $sharedStrings = (string) $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();

        if (is_file($temp)) {
            unlink($temp);
        }

        $this->assertStringContainsString('CARGO', $sharedStrings);
        $this->assertStringContainsString('Guarda Con Cargo', $sharedStrings);
        $this->assertStringNotContainsString('Supervisor Con Cargo', $sharedStrings);
    }

    public function test_datatable_requires_view_permission(): void
    {
        $user = User::factory()->create(['must_change_password' => false]);

        $this->actingAs($user)
            ->getJson(route('gestion-humana.cursos.registros.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
            ]))
            ->assertForbidden();
    }

    public function test_bulk_selectable_returns_eligible_rows_for_editors(): void
    {
        $editor = $this->editorUser();
        $tipo = CursoTipo::factory()->create();

        $pendiente = $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'estado' => EmployeeCurso::ESTADO_PENDIENTE,
            'document_number' => '9001',
        ]);
        $this->createCursoWithActiveFicha([
            'curso_tipo_id' => $tipo->id,
            'estado' => EmployeeCurso::ESTADO_SOLICITADO,
            'document_number' => '9002',
        ]);

        $this->actingAs($editor)
            ->getJson(route('gestion-humana.cursos.registros.bulk-selectable'))
            ->assertOk()
            ->assertJsonPath('meta.count', 1)
            ->assertJsonFragment(['id' => $pendiente->id, 'document_number' => '9001']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCursoWithActiveFicha(array $attributes, string $cargo = ''): EmployeeCurso
    {
        $curso = EmployeeCurso::factory()->create($attributes);

        EmployeeFichaProfile::query()->create([
            'document_number' => $curso->document_number,
            'full_name' => $curso->full_name,
            'employment_status' => EmployeeFichaProfile::STATUS_ACTIVO,
            'position_name' => $cargo !== '' ? $cargo : null,
        ]);

        return $curso;
    }

    private function viewerUser(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo([
            'view.board.gestion_humana.cursos',
            'cursos.view',
        ]);

        return $user;
    }

    private function editorUser(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo([
            'view.board.gestion_humana.cursos',
            'cursos.view',
            'cursos.edit',
        ]);

        return $user;
    }
}
