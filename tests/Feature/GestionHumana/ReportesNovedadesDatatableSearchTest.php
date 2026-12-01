<?php

namespace Tests\Feature\GestionHumana;

use App\Models\ReportesNovedadesIncapacidad;
use App\Models\ReportesNovedadesPermiso;
use App\Models\ReportesNovedadesRetiro;
use App\Models\ReportesNovedadesVacacion;
use App\Models\User;
use App\Support\PermissionCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * El buscador propio del DataTable (search[value]) debe acotar el listado
 * en las cuatro hojas de Reportes de novedades, no solo el filtro GET `q`.
 */
class ReportesNovedadesDatatableSearchTest extends TestCase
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

    public function test_vacaciones_datatable_respects_datatable_search(): void
    {
        $user = $this->sheetEditor('vacaciones');

        ReportesNovedadesVacacion::query()->create($this->vacacionRow('ALFA UNO', '1234567890'));
        ReportesNovedadesVacacion::query()->create($this->vacacionRow('ZETA DOS', '9876543210'));

        $this->assertSearchMatchesOne($user, 'vacaciones', 'ALFA UNO', 'ALFA UNO');
        $this->assertSearchMatchesOne($user, 'vacaciones', '9876543210', 'ZETA DOS');
    }

    public function test_permisos_datatable_respects_datatable_search(): void
    {
        $user = $this->sheetEditor('permisos');

        ReportesNovedadesPermiso::query()->create($this->permisoRow('ALFA UNO', '1234567890'));
        ReportesNovedadesPermiso::query()->create($this->permisoRow('ZETA DOS', '9876543210'));

        $this->assertSearchMatchesOne($user, 'permisos', 'ALFA UNO', 'ALFA UNO');
        $this->assertSearchMatchesOne($user, 'permisos', '9876543210', 'ZETA DOS');
    }

    public function test_incapacidades_datatable_respects_datatable_search(): void
    {
        $user = $this->sheetEditor('incapacidades');

        ReportesNovedadesIncapacidad::query()->create($this->incapacidadRow('ALFA UNO', '1234567890'));
        ReportesNovedadesIncapacidad::query()->create($this->incapacidadRow('ZETA DOS', '9876543210'));

        $this->assertSearchMatchesOne($user, 'incapacidades', 'ALFA UNO', 'ALFA UNO');
        $this->assertSearchMatchesOne($user, 'incapacidades', '9876543210', 'ZETA DOS');
    }

    public function test_retiros_datatable_respects_datatable_search(): void
    {
        $user = $this->sheetEditor('retiros');

        ReportesNovedadesRetiro::query()->create($this->retiroRow('ALFA UNO', '1234567890'));
        ReportesNovedadesRetiro::query()->create($this->retiroRow('ZETA DOS', '9876543210'));

        $this->assertSearchMatchesOne($user, 'retiros', 'ALFA UNO', 'ALFA UNO');
        $this->assertSearchMatchesOne($user, 'retiros', '9876543210', 'ZETA DOS');
    }

    public function test_search_se_combina_con_el_filtro_q_del_panel(): void
    {
        $user = $this->sheetEditor('vacaciones');

        ReportesNovedadesVacacion::query()->create($this->vacacionRow('ALFA UNO', '1234567890'));
        ReportesNovedadesVacacion::query()->create($this->vacacionRow('ALFA DOS', '2222222222'));

        $response = $this->actingAs($user)
            ->getJson(route('gestion-humana.reportes-novedades.vacaciones.datatable', array_merge(
                $this->periodParams(),
                ['q' => 'ALFA', 'search' => ['value' => 'DOS']],
            )))
            ->assertOk();

        $this->assertSame(1, $response->json('recordsFiltered'));
        $this->assertStringContainsString('ALFA DOS', (string) $response->json('data.0.1'));
    }

    private function assertSearchMatchesOne(User $user, string $sheet, string $term, string $expectedName): void
    {
        $response = $this->actingAs($user)
            ->getJson(route(
                "gestion-humana.reportes-novedades.{$sheet}.datatable",
                array_merge($this->periodParams(), ['search' => ['value' => $term]]),
            ))
            ->assertOk();

        $this->assertSame(1, $response->json('recordsFiltered'));
        $this->assertStringContainsString($expectedName, (string) $response->json('data.0.1'));
    }

    private function sheetEditor(string $sheet): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->givePermissionTo("reportes_novedades.{$sheet}.edit");

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function periodParams(): array
    {
        return [
            'fecha_desde' => '2020-01-01',
            'fecha_hasta' => '2030-12-31',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function vacacionRow(string $name, string $documentNumber): array
    {
        return [
            'document_number' => $documentNumber,
            'employee_name' => $name,
            'novedad' => 'VACACIONES DISF',
            'dias_novedad' => 5,
            'fecha_inicio' => '2026-09-01',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function permisoRow(string $name, string $documentNumber): array
    {
        return [
            'document_number' => $documentNumber,
            'employee_name' => $name,
            'novedad' => 'LUTO',
            'dias_novedad' => 3,
            'fecha_inicio' => '2026-09-01',
            'fecha_fin' => '2026-09-02',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function incapacidadRow(string $name, string $documentNumber): array
    {
        return [
            'document_number' => $documentNumber,
            'employee_name' => $name,
            'tipo_incapacidad' => 'EG',
            'dias' => 4,
            'fecha_inicio' => '2026-09-01',
            'fecha_fin' => '2026-09-02',
            'extemporanea' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function retiroRow(string $name, string $documentNumber): array
    {
        return [
            'document_number' => $documentNumber,
            'employee_name' => $name,
            'novedad' => 'RETIRO',
            'fecha_retiro' => '2026-09-01',
            'motivo_retiro' => 'RENUNCIA',
        ];
    }
}
