<?php

namespace Tests\Unit\Services\GestionHumana;

use App\Models\ReportesNovedadesIncapacidad;
use App\Models\ReportesNovedadesPermiso;
use App\Models\ReportesNovedadesRetiro;
use App\Models\ReportesNovedadesVacacion;
use App\Services\GestionHumana\NovedadesOverlapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Cruce entre novedades al registrar un alta (solape inclusivo, sin contar la hoja de origen).
 */
class NovedadesOverlapServiceTest extends TestCase
{
    use RefreshDatabase;

    private NovedadesOverlapService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(NovedadesOverlapService::class);
    }

    public function test_partial_overlap_is_detected(): void
    {
        $this->seedVacacion('1111', '2026-12-01', '2026-12-05');

        $conflicts = $this->service->findOverlaps('1111', '2026-12-04', '2026-12-10', 'permisos');

        $this->assertCount(1, $conflicts);
        $this->assertSame('vacaciones', $conflicts[0]['sheet']);
        $this->assertSame('Vacaciones', $conflicts[0]['sheet_label']);
    }

    public function test_different_documents_do_not_overlap(): void
    {
        $this->seedVacacion('1111', '2026-12-01', '2026-12-05');

        $conflicts = $this->service->findOverlaps('2222', '2026-12-01', '2026-12-05', 'permisos');

        $this->assertSame([], $conflicts);
    }

    public function test_adjacent_ranges_without_shared_day_do_not_overlap(): void
    {
        $this->seedVacacion('1111', '2026-12-01', '2026-12-05');

        // Empieza el día siguiente al fin de la vacación: no comparten ningún día.
        $conflicts = $this->service->findOverlaps('1111', '2026-12-06', '2026-12-10', 'permisos');

        $this->assertSame([], $conflicts);
    }

    public function test_same_boundary_day_counts_as_overlap(): void
    {
        $this->seedVacacion('1111', '2026-12-01', '2026-12-05');

        // Comparten solo el 05: el solape es inclusivo.
        $conflicts = $this->service->findOverlaps('1111', '2026-12-05', '2026-12-09', 'permisos');

        $this->assertCount(1, $conflicts);
    }

    public function test_open_ended_existing_novelty_always_overlaps_future_dates(): void
    {
        $this->seedVacacion('1111', '2026-12-01', null);

        $conflicts = $this->service->findOverlaps('1111', '2027-03-10', '2027-03-12', 'permisos');

        $this->assertCount(1, $conflicts);
        $this->assertTrue($conflicts[0]['open_ended']);
        $this->assertStringContainsString('sin fecha fin', $conflicts[0]['detail']);
    }

    public function test_origin_sheet_is_excluded_from_its_own_check(): void
    {
        $this->seedVacacion('1111', '2026-12-01', '2026-12-05');

        // Al registrar vacaciones no se compara contra otras vacaciones del mismo empleado.
        $conflicts = $this->service->findOverlaps('1111', '2026-12-01', '2026-12-05', 'vacaciones');

        $this->assertSame([], $conflicts);
    }

    public function test_incapacidades_and_permisos_are_detected(): void
    {
        ReportesNovedadesIncapacidad::query()->create([
            'document_number' => '1111',
            'employee_name' => 'Empleado',
            'tipo_incapacidad' => 'ARL',
            'dias' => 3,
            'fecha_inicio' => '2026-12-02',
            'fecha_fin' => '2026-12-04',
        ]);
        ReportesNovedadesPermiso::query()->create([
            'document_number' => '1111',
            'employee_name' => 'Empleado',
            'novedad' => 'PERMISO REMUNERADO',
            'dias_novedad' => 1,
            'fecha_inicio' => '2026-12-03',
            'fecha_fin' => '2026-12-03',
        ]);

        $conflicts = $this->service->findOverlaps('1111', '2026-12-01', '2026-12-05', 'vacaciones');

        $sheets = array_column($conflicts, 'sheet');
        $this->assertContains('incapacidades', $sheets);
        $this->assertContains('permisos', $sheets);
    }

    public function test_retiros_are_a_source_using_fecha_retiro_and_skip_annulled(): void
    {
        $this->seedRetiro('1111', '2026-12-03');
        $anulado = $this->seedRetiro('1111', '2026-12-03');
        $anulado->delete();

        $conflicts = $this->service->findOverlaps('1111', '2026-12-01', '2026-12-05', 'permisos');

        $this->assertCount(1, $conflicts);
        $this->assertSame('retiros', $conflicts[0]['sheet']);
        $this->assertSame('Retiros', $conflicts[0]['sheet_label']);
    }

    public function test_retiro_outside_the_range_is_ignored(): void
    {
        $this->seedRetiro('1111', '2026-12-20');

        $conflicts = $this->service->findOverlaps('1111', '2026-12-01', '2026-12-05', 'permisos');

        $this->assertSame([], $conflicts);
    }

    public function test_assert_acknowledged_throws_without_confirmation(): void
    {
        $this->seedVacacion('1111', '2026-12-01', '2026-12-05');

        $this->expectException(ValidationException::class);

        $this->service->assertAcknowledged('1111', '2026-12-01', '2026-12-05', 'permisos', false);
    }

    public function test_assert_acknowledged_returns_conflicts_when_confirmed(): void
    {
        $this->seedVacacion('1111', '2026-12-01', '2026-12-05');

        $conflicts = $this->service->assertAcknowledged('1111', '2026-12-01', '2026-12-05', 'permisos', true);

        $this->assertCount(1, $conflicts);
    }

    public function test_assert_acknowledged_passes_without_conflicts(): void
    {
        $conflicts = $this->service->assertAcknowledged('9999', '2026-12-01', '2026-12-05', 'permisos', false);

        $this->assertSame([], $conflicts);
    }

    public function test_empty_document_number_never_conflicts(): void
    {
        $conflicts = $this->service->findOverlaps('   ', '2026-12-01', '2026-12-05', 'permisos');

        $this->assertSame([], $conflicts);
    }

    private function seedVacacion(string $document, string $start, ?string $end): ReportesNovedadesVacacion
    {
        return ReportesNovedadesVacacion::query()->create([
            'document_number' => $document,
            'employee_name' => 'Empleado Prueba',
            'novedad' => 'VACACIONES DISF',
            'dias_novedad' => 5,
            'fecha_inicio' => $start,
            'fecha_fin' => $end,
        ]);
    }

    private function seedRetiro(string $document, string $fechaRetiro): ReportesNovedadesRetiro
    {
        return ReportesNovedadesRetiro::query()->create([
            'document_number' => $document,
            'employee_name' => 'Empleado Prueba',
            'novedad' => 'RETIRO',
            'fecha_retiro' => $fechaRetiro,
        ]);
    }
}
