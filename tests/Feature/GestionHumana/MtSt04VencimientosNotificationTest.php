<?php

namespace Tests\Feature\GestionHumana;

use App\Mail\MtSt04VencimientosDigestMail;
use App\Models\AuditLog;
use App\Models\EmployeeFichaProfile;
use App\Models\MtSt04Registro;
use App\Models\MtSt04VencimientosDigestSnapshot;
use App\Models\NotificationEmail;
use App\Models\NotificationType;
use App\Services\GestionHumana\MtSt04VencimientosNotificationService;
use App\Support\PermissionCatalog;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class MtSt04VencimientosNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
        PermissionCatalog::sync();
        Carbon::setTestNow(Carbon::parse('2026-12-03 06:25:00', 'America/Bogota'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_first_run_with_alerts_sends_digest(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-20');

        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);

        $snapshot = MtSt04VencimientosDigestSnapshot::query()->latest('id')->firstOrFail();
        $this->assertTrue($snapshot->sent);
        $this->assertSame('first', $snapshot->reason);
        $this->assertSame(1, $snapshot->employees_count);
        $this->assertSame(1, $snapshot->alerts_count);
        $this->assertNotNull($snapshot->sent_at);
    }

    public function test_second_identical_run_does_not_send(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-20');

        Artisan::call('mt_st_04:send-vencimientos-digest');
        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);

        Mail::fake();
        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertNothingSent();
        $this->assertSame(1, MtSt04VencimientosDigestSnapshot::query()->count());
    }

    public function test_next_day_only_days_changed_does_not_send(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCERA, '2026-12-20');

        Artisan::call('mt_st_04:send-vencimientos-digest', ['--date' => '2026-12-03']);
        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);

        Mail::fake();
        // Mismo estado y fecha de vencimiento: solo cambian los días transcurridos.
        Artisan::call('mt_st_04:send-vencimientos-digest', ['--date' => '2026-12-04']);

        Mail::assertNothingSent();
    }

    public function test_vencera_to_vencido_sends_again(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $registro = $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCERA, '2026-12-20');

        Artisan::call('mt_st_04:send-vencimientos-digest');
        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);

        // El sync nocturno persistió el cambio de estado.
        $registro->update(['estado_1' => MtSt04Registro::ESTADO_VENCIDO]);

        Mail::fake();
        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);
        $this->assertSame('changed', MtSt04VencimientosDigestSnapshot::query()->latest('id')->value('reason'));
    }

    public function test_new_alert_sends_again(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCERA, '2026-12-20');

        Artisan::call('mt_st_04:send-vencimientos-digest');
        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);

        $this->createFicha('1002', 'LUIS GOMEZ');
        $this->createRegistro('1002', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        Mail::fake();
        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertSent(MtSt04VencimientosDigestMail::class, function (MtSt04VencimientosDigestMail $mail): bool {
            return $mail->totalEmployees === 2;
        });
    }

    public function test_resolved_alert_with_remaining_alerts_sends_again(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createFicha('1002', 'LUIS GOMEZ');
        $registro1 = $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');
        $this->createRegistro('1002', MtSt04Registro::ESTADO_VENCERA, '2026-12-20');

        Artisan::call('mt_st_04:send-vencimientos-digest');
        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);

        // Primer empleado renovó el examen: sale de la alerta.
        $registro1->update([
            'estado_1' => MtSt04Registro::ESTADO_VIGENTE,
            'fecha_vencimiento_1' => '2027-11-01',
        ]);

        Mail::fake();
        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertSent(MtSt04VencimientosDigestMail::class, function (MtSt04VencimientosDigestMail $mail): bool {
            return $mail->totalEmployees === 1;
        });
    }

    public function test_all_alerts_resolved_does_not_send_and_stores_empty_snapshot(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $registro = $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        Artisan::call('mt_st_04:send-vencimientos-digest');
        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);

        $registro->update([
            'estado_1' => MtSt04Registro::ESTADO_VIGENTE,
            'fecha_vencimiento_1' => '2027-11-01',
        ]);

        Mail::fake();
        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertNothingSent();

        $snapshot = MtSt04VencimientosDigestSnapshot::query()->latest('id')->firstOrFail();
        $this->assertFalse($snapshot->sent);
        $this->assertSame('empty', $snapshot->reason);
        $this->assertSame(0, $snapshot->employees_count);
    }

    public function test_empty_list_then_new_alert_sends_again(): void
    {
        Mail::fake();

        // Sin filas: la primera corrida no envía nada.
        Artisan::call('mt_st_04:send-vencimientos-digest');
        Mail::assertNothingSent();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);
    }

    public function test_force_resends_even_without_changes(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        Artisan::call('mt_st_04:send-vencimientos-digest');
        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);

        Mail::fake();
        Artisan::call('mt_st_04:send-vencimientos-digest', ['--force' => true]);

        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);
        $this->assertSame('forced', MtSt04VencimientosDigestSnapshot::query()->latest('id')->value('reason'));
    }

    public function test_force_without_alerts_does_not_send(): void
    {
        Mail::fake();

        Artisan::call('mt_st_04:send-vencimientos-digest', ['--force' => true]);

        Mail::assertNothingSent();
    }

    public function test_dry_run_does_not_send_or_persist_snapshot(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        $this->artisan('mt_st_04:send-vencimientos-digest', ['--dry-run' => true])
            ->assertSuccessful()
            ->expectsOutputToContain('Dry-run');

        Mail::assertNothingSent();
        $this->assertSame(0, MtSt04VencimientosDigestSnapshot::query()->count());
    }

    public function test_one_row_per_employee_with_both_exams(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ', 'SUPERVISOR');
        $this->createRegistro(
            '1001',
            MtSt04Registro::ESTADO_VENCIDO,
            '2026-11-01',
            MtSt04Registro::ESTADO_VENCERA,
            '2026-12-20',
        );

        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertSent(MtSt04VencimientosDigestMail::class, function (MtSt04VencimientosDigestMail $mail): bool {
            if (count($mail->employees) !== 1) {
                return false;
            }

            $employee = $mail->employees[0];

            return $employee['psicofisico'] !== null
                && $employee['psicosensometrico'] !== null
                && $mail->alertsCount === 2
                && $mail->totalEmployees === 1;
        });
    }

    public function test_excludes_states_outside_the_alert_window(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VIGENTE, '2027-06-01');

        $this->createFicha('1002', 'LUIS GOMEZ', 'GUARDA');
        $this->createRegistro('1002', MtSt04Registro::ESTADO_VIGENTE, '2027-06-01', MtSt04Registro::ESTADO_NO_APLICA, null);

        $this->createFicha('1003', 'MARIA DIAZ');
        $this->createRegistro('1003', null, null, null, null);

        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertNothingSent();

        // Lista vacía: se guarda constancia con sent=false/empty para que la próxima alerta dispare.
        $snapshot = MtSt04VencimientosDigestSnapshot::query()->latest('id')->firstOrFail();
        $this->assertFalse($snapshot->sent);
        $this->assertSame('empty', $snapshot->reason);
        $this->assertSame(0, $snapshot->alerts_count);
    }

    public function test_excludes_desvinculados_sin_ficha_and_requires_psicofisicos_false(): void
    {
        Mail::fake();

        // Desvinculado con alerta: fuera.
        $this->createFicha('1001', 'ANA PEREZ', 'SUPERVISOR', [
            'employment_status' => EmployeeFichaProfile::STATUS_DESVINCULADO,
        ]);
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        // Sin Ficha: fuera.
        $this->createRegistro('1002', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        // Requiere psicofísicos = false: fuera.
        $this->createFicha('1003', 'MARIA DIAZ', 'SUPERVISOR', ['requires_psicofisicos' => false]);
        $this->createRegistro('1003', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertNothingSent();
    }

    public function test_uses_configured_recipients(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        $type = $this->mtSt04NotificationType();
        $email = NotificationEmail::query()->create([
            'name' => 'gh@example.com',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $type->notificationEmails()->attach($email->id);

        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertSent(MtSt04VencimientosDigestMail::class, function (MtSt04VencimientosDigestMail $mail): bool {
            return $mail->hasTo('gh@example.com');
        });
    }

    public function test_falls_back_when_no_recipients_configured(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        $this->mtSt04NotificationType()->notificationEmails()->detach();

        Artisan::call('mt_st_04:send-vencimientos-digest');

        Mail::assertSent(MtSt04VencimientosDigestMail::class, function (MtSt04VencimientosDigestMail $mail): bool {
            return $mail->hasTo((string) config('notifications.fallback_recipient'));
        });
    }

    public function test_days_labels_reflect_reference_date(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-28');
        $this->createFicha('1002', 'LUIS GOMEZ');
        $this->createRegistro('1002', MtSt04Registro::ESTADO_VENCERA, '2026-12-08');

        Artisan::call('mt_st_04:send-vencimientos-digest', ['--date' => '2026-12-03']);

        Mail::assertSent(MtSt04VencimientosDigestMail::class, function (MtSt04VencimientosDigestMail $mail): bool {
            $labels = collect($mail->employees)
                ->map(fn (array $row): string => (string) $row['psicofisico']['days_label'])
                ->sort()
                ->values()
                ->all();

            return $labels === ['en 5 días', 'hace 5 días'];
        });
    }

    public function test_sync_estados_with_notify_recalculates_before_sending(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ', 'SUPERVISOR');

        // Estado persistido desactualizado; el sync debe pasarlo a VENCERA antes del digest.
        $registro = MtSt04Registro::factory()->create([
            'document_number' => '1001',
            'fecha_examen_1' => '2025-12-04',
            'fecha_vencimiento_1' => '2026-12-03',
            'estado_1' => MtSt04Registro::ESTADO_VIGENTE,
            'fecha_examen_2' => null,
            'fecha_vencimiento_2' => null,
            'estado_2' => null,
        ]);

        Artisan::call('mt_st_04:sync-estados', ['--date' => '2026-12-03', '--notify' => true]);

        $this->assertSame(MtSt04Registro::ESTADO_VENCERA, $registro->fresh()->estado_1);
        Mail::assertSent(MtSt04VencimientosDigestMail::class, 1);
        $this->assertSame(1, MtSt04VencimientosDigestSnapshot::query()->where('sent', true)->count());
    }

    public function test_sync_estados_without_notify_does_not_send(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ', 'SUPERVISOR');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        Artisan::call('mt_st_04:sync-estados');

        Mail::assertNothingSent();
    }

    public function test_sync_estados_with_notify_and_dry_run_does_not_send(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ', 'SUPERVISOR');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        Artisan::call('mt_st_04:sync-estados', ['--dry-run' => true, '--notify' => true]);

        Mail::assertNothingSent();
    }

    public function test_schedule_runs_sync_with_notify_at_0625_bogota(): void
    {
        $events = collect(app(Schedule::class)->events());

        $match = $events->first(function ($event): bool {
            return str_contains((string) ($event->command ?? ''), 'mt_st_04:sync-estados');
        });

        $this->assertNotNull($match, 'Schedule debe incluir mt_st_04:sync-estados');
        $this->assertStringContainsString('--notify', (string) $match->command);
        $this->assertSame('25 6 * * *', $match->expression);
        $this->assertSame('America/Bogota', (string) $match->timezone);
    }

    public function test_audits_successful_and_failed_digest_without_pii(): void
    {
        Mail::fake();

        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        Artisan::call('mt_st_04:send-vencimientos-digest');

        $this->assertDatabaseHas('audit_logs', [
            'module' => 'mt_st_04',
            'event_type' => 'notification',
            'action' => 'send_vencimientos_digest',
        ]);

        $log = AuditLog::query()
            ->where('action', 'send_vencimientos_digest')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(1, $log->metadata['employees']);
        $this->assertSame('first', $log->metadata['reason']);
        $this->assertStringNotContainsString('ANA PEREZ', (string) json_encode($log->metadata));
        $this->assertStringNotContainsString('1001', (string) json_encode($log->metadata));
    }

    public function test_mail_failure_audits_and_does_not_persist_snapshot(): void
    {
        $this->createFicha('1001', 'ANA PEREZ');
        $this->createRegistro('1001', MtSt04Registro::ESTADO_VENCIDO, '2026-11-01');

        Mail::shouldReceive('to')
            ->once()
            ->andThrow(new RuntimeException('smtp no disponible'));

        $this->artisan('mt_st_04:send-vencimientos-digest')->assertFailed();

        $this->assertSame(0, MtSt04VencimientosDigestSnapshot::query()->count());
        $this->assertDatabaseHas('audit_logs', [
            'module' => 'mt_st_04',
            'event_type' => 'notification',
            'action' => 'send_vencimientos_digest_failed',
        ]);
    }

    public function test_sync_with_notify_keeps_success_when_mail_fails(): void
    {
        $this->createFicha('1001', 'ANA PEREZ', 'SUPERVISOR');

        // Examen 2025-11-02 → vencimiento 2026-11-01: el sync lo deja VENCIDO y el digest intenta enviar.
        MtSt04Registro::factory()->create([
            'document_number' => '1001',
            'fecha_examen_1' => '2025-11-02',
            'fecha_vencimiento_1' => '2026-11-01',
            'estado_1' => MtSt04Registro::ESTADO_VENCIDO,
            'fecha_examen_2' => null,
            'fecha_vencimiento_2' => null,
            'estado_2' => null,
        ]);

        Mail::shouldReceive('to')
            ->once()
            ->andThrow(new RuntimeException('smtp no disponible'));

        Artisan::call('mt_st_04:sync-estados', ['--notify' => true]);

        $this->assertSame(0, MtSt04VencimientosDigestSnapshot::query()->count());
        $this->assertDatabaseHas('audit_logs', [
            'module' => 'mt_st_04',
            'action' => 'sync_estados',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'module' => 'mt_st_04',
            'action' => 'send_vencimientos_digest_failed',
        ]);
    }

    public function test_snapshot_hash_ignores_days_and_identity_fields(): void
    {
        $service = app(MtSt04VencimientosNotificationService::class);

        $base = [
            'document_number' => '1001',
            'full_name' => 'ANA PEREZ',
            'position_name' => 'SUPERVISOR',
            'city' => 'BOGOTA',
            'exam_kind' => 'psicofisico',
            'exam_label' => 'Psicofísico (armas)',
            'estado' => 'VENCIDO',
            'fecha_vencimiento' => Carbon::parse('2026-11-01'),
            'days' => -32,
            'days_label' => 'hace 32 días',
        ];

        $same = array_merge($base, [
            'full_name' => 'OTRO NOMBRE',
            'position_name' => 'OPERADOR',
            'city' => 'MEDELLIN',
            'days' => -10,
            'days_label' => 'hace 10 días',
        ]);

        $changed = array_merge($base, ['estado' => 'VENCERA']);

        $this->assertSame($service->snapshotHash([$base]), $service->snapshotHash([$same]));
        $this->assertNotSame($service->snapshotHash([$base]), $service->snapshotHash([$changed]));
    }

    public function test_digest_mail_renders_table_and_escapes_pipes(): void
    {
        $employee = [
            'document_number' => '1020304050',
            'full_name' => 'PEREZ | GOMEZ',
            'position_name' => 'SUPERVISOR',
            'city' => 'BOGOTA',
            'psicofisico' => [
                'estado' => 'VENCIDO',
                'fecha_vencimiento' => Carbon::parse('2026-11-01'),
                'days_label' => 'hace 32 días',
            ],
            'psicosensometrico' => null,
            'worst_state' => 'VENCIDO',
            'earliest_vencimiento' => Carbon::parse('2026-11-01'),
        ];

        $mail = new MtSt04VencimientosDigestMail(
            asOf: Carbon::parse('2026-12-03'),
            employees: [$employee],
            totalEmployees: 1,
            alertsCount: 1,
            vencidosCount: 1,
            venceraCount: 0,
            reason: 'first',
            truncated: false,
            matrizUrl: 'https://example.test/matriz',
        );

        $html = $mail->render();

        $this->assertStringContainsString('<table', $html);
        $this->assertStringContainsString('PEREZ | GOMEZ', $html);
        $this->assertStringContainsString('VENCIDO', $html);
        $this->assertStringContainsString('hace 32 días', $html);
        $this->assertStringContainsString('Vencidos (1 empleado)', $html);
        $this->assertStringContainsString('Abrir matriz MT-ST-04', $html);
    }

    private function mtSt04NotificationType(): NotificationType
    {
        return NotificationType::query()
            ->where('module', NotificationType::MODULE_GESTION_HUMANA)
            ->where('slug', NotificationType::SLUG_MT_ST_04_VENCIMIENTOS)
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createFicha(
        string $documentNumber,
        string $fullName,
        string $positionName = 'SUPERVISOR',
        array $overrides = [],
    ): EmployeeFichaProfile {
        return EmployeeFichaProfile::query()->create(array_merge([
            'document_number' => $documentNumber,
            'full_name' => $fullName,
            'position_name' => $positionName,
            'employment_status' => EmployeeFichaProfile::STATUS_ACTIVO,
            'requires_psicofisicos' => true,
        ], $overrides));
    }

    private function createRegistro(
        string $documentNumber,
        ?string $estado1,
        ?string $vencimiento1,
        ?string $estado2 = null,
        ?string $vencimiento2 = null,
    ): MtSt04Registro {
        return MtSt04Registro::factory()->create([
            'document_number' => $documentNumber,
            'estado_1' => $estado1,
            'fecha_vencimiento_1' => $vencimiento1,
            'estado_2' => $estado2,
            'fecha_vencimiento_2' => $vencimiento2,
        ]);
    }
}
