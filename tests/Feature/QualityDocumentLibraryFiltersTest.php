<?php

namespace Tests\Feature;

use App\Models\QualityDocument;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\QualityDocumentDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QualityDocumentLibraryFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_demo_seeder_creates_gestion_humana_library_documents(): void
    {
        $this->seed(QualityDocumentDemoSeeder::class);

        $areaDocuments = QualityDocument::query()
            ->forArea('gestion_humana')
            ->get();

        $this->assertGreaterThanOrEqual(10, $areaDocuments->count());
        $this->assertTrue($areaDocuments->contains(fn (QualityDocument $d) => $d->code === 'GH-PR-001'));
        $this->assertTrue($areaDocuments->contains(fn (QualityDocument $d) => $d->type === QualityDocument::TYPE_LINK));
    }

    public function test_demo_seeder_is_idempotent_and_keeps_texts_uppercase(): void
    {
        $this->seed(QualityDocumentDemoSeeder::class);
        $this->seed(QualityDocumentDemoSeeder::class);

        $this->assertSame(
            1,
            QualityDocument::query()->where('code', 'GH-PR-001')->count()
        );

        $document = QualityDocument::query()->where('code', 'GH-PR-001')->firstOrFail();

        $this->assertSame('PROCEDIMIENTO DE SELECCIÓN Y CONTRATACIÓN DE PERSONAL', $document->title);
        // Claves técnicas de catálogo se conservan en minúsculas.
        $this->assertSame('procedimiento', $document->document_type);
    }

    public function test_library_shows_only_documents_of_the_requested_area(): void
    {
        $this->seed(QualityDocumentDemoSeeder::class);
        $viewer = $this->areaUser('gestion_humana');

        $response = $this->actingAs($viewer)
            ->get(route('quality-documents.library.index', ['module' => 'gestion_humana']));

        $response->assertOk();
        $response->assertSee('GH-PR-001');
        $response->assertSee('GH-FR-010');
        // El documento inactivo del seeder no se lista en la biblioteca.
        $response->assertDontSee('GH-PR-004');
    }

    public function test_library_filters_by_text_and_catalog_values(): void
    {
        $this->seed(QualityDocumentDemoSeeder::class);
        $viewer = $this->areaUser('gestion_humana');

        $byText = $this->actingAs($viewer)->get(route('quality-documents.library.index', [
            'module' => 'gestion_humana',
            'q' => 'vacaciones',
        ]));

        $byText->assertOk();
        $byText->assertSee('GH-FR-010');
        $byText->assertDontSee('GH-MN-001');

        $byType = $this->actingAs($viewer)->get(route('quality-documents.library.index', [
            'module' => 'gestion_humana',
            'document_type' => 'perfil_cargo',
        ]));

        $byType->assertOk();
        $byType->assertSee('GH-PC-014');
        $byType->assertDontSee('GH-FR-010');
    }

    public function test_library_filters_by_updated_date_range(): void
    {
        $this->seed(QualityDocumentDemoSeeder::class);
        $viewer = $this->areaUser('gestion_humana');

        $response = $this->actingAs($viewer)->get(route('quality-documents.library.index', [
            'module' => 'gestion_humana',
            'updated_from' => '2026-11-01',
            'updated_to' => '2026-12-31',
        ]));

        $response->assertOk();
        $response->assertSee('GH-MN-001');
        $response->assertDontSee('GH-RG-004');
    }

    public function test_library_ignores_invalid_catalog_filter_values(): void
    {
        $this->seed(QualityDocumentDemoSeeder::class);
        $viewer = $this->areaUser('gestion_humana');

        $response = $this->actingAs($viewer)->get(route('quality-documents.library.index', [
            'module' => 'gestion_humana',
            'process_key' => 'proceso_inexistente',
            'resource' => 'otro',
        ]));

        $response->assertOk();
        $response->assertSee('GH-PR-001');
    }

    public function test_library_export_respects_filters(): void
    {
        $this->seed(QualityDocumentDemoSeeder::class);
        $viewer = $this->areaUser('gestion_humana');

        // El export hereda los filtros activos del listado (mismo query string).
        $response = $this->actingAs($viewer)
            ->get(route('quality-documents.library.export', [
                'module' => 'gestion_humana',
                'document_type' => 'manual',
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'biblioteca_calidad_',
            (string) $response->headers->get('content-disposition')
        );
    }

    private function areaUser(string $areaKey): User
    {
        $user = User::factory()->create([
            'area_key' => $areaKey,
            'must_change_password' => false,
        ]);
        $user->assignRole('usuario');

        return $user;
    }
}
