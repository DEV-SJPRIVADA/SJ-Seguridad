<?php

namespace App\Services\GestionHumana;

use App\Mail\MtSt04VencimientosDigestMail;
use App\Models\EmployeeFichaProfile;
use App\Models\MtSt04Registro;
use App\Models\MtSt04VencimientosDigestSnapshot;
use App\Models\NotificationType;
use App\Services\Notifications\NotificationConfigService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Digest MT-ST-04: empleados con exámenes VENCERA/VENCIDO, enviado solo cuando
 * cambia el conjunto de alertas (hash normalizado contra el último snapshot).
 */
class MtSt04VencimientosNotificationService
{
    public const EXAM_KIND_PSICOFISICO = 'psicofisico';

    public const EXAM_KIND_PSICOSENSOMETRICO = 'psicosensometrico';

    /** Tope de empleados en el cuerpo del correo (el resto se resume en una nota). */
    public const MAX_EMAIL_EMPLOYEES = 200;

    /** @var list<string> */
    private const ALERT_STATES = [
        MtSt04Registro::ESTADO_VENCERA,
        MtSt04Registro::ESTADO_VENCIDO,
    ];

    public function __construct(
        private readonly NotificationConfigService $notificationConfig,
        private readonly MtSt04AuditLogService $auditLogService,
    ) {}

    /**
     * Alerta por examen en estado VENCERA/VENCIDO de empleados activos con Ficha.
     *
     * @return list<array{
     *     document_number: string,
     *     full_name: string,
     *     position_name: string,
     *     city: string,
     *     exam_kind: string,
     *     exam_label: string,
     *     estado: string,
     *     fecha_vencimiento: Carbon,
     *     days: int,
     *     days_label: string,
     * }>
     */
    public function collectAlerts(Carbon $asOf): array
    {
        $asOf = $asOf->copy()->startOfDay();

        $rows = MtSt04Registro::query()
            ->leftJoin(
                'employee_ficha_profiles as ficha',
                'ficha.document_number',
                '=',
                'mt_st_04_registros.document_number',
            )
            ->select([
                'mt_st_04_registros.document_number',
                'mt_st_04_registros.estado_1',
                'mt_st_04_registros.fecha_vencimiento_1',
                'mt_st_04_registros.estado_2',
                'mt_st_04_registros.fecha_vencimiento_2',
                'ficha.full_name as ficha_full_name',
                'ficha.position_name as ficha_position_name',
                // Ciudad efectiva: trabajo y, si está vacía, residencia (misma regla que la matriz).
                DB::raw(EmployeeFichaProfile::displayCitySql('ficha').' as ficha_city'),
            ])
            // Debe tener Ficha activa: excluye desvinculados y cédulas sin Ficha.
            ->whereNotNull('ficha.id')
            ->where('ficha.employment_status', EmployeeFichaProfile::STATUS_ACTIVO)
            // Solo requiere psicofísicos (true) o sin dato (null); excluye false explícito.
            ->where(function ($inner): void {
                $inner->whereNull('ficha.requires_psicofisicos')
                    ->orWhere('ficha.requires_psicofisicos', true);
            })
            ->where(function ($inner): void {
                $inner->whereIn('mt_st_04_registros.estado_1', self::ALERT_STATES)
                    ->orWhereIn('mt_st_04_registros.estado_2', self::ALERT_STATES);
            })
            ->orderBy('mt_st_04_registros.document_number')
            ->get();

        $alerts = [];

        foreach ($rows as $row) {
            $documentNumber = (string) $row->document_number;
            $fullName = trim((string) ($row->ficha_full_name ?? ''));

            foreach ($this->examDefinitions() as $examKind => $definition) {
                $estado = (string) ($row->{$definition['estado_column']} ?? '');
                $vencimiento = $row->{$definition['vencimiento_column']};

                // Excluye NO APLICA, VIGENTE, null y cualquier estado ajeno a la alerta.
                if (! in_array($estado, self::ALERT_STATES, true) || $vencimiento === null) {
                    continue;
                }

                /** @var Carbon $fechaVencimiento */
                $fechaVencimiento = Carbon::parse($vencimiento)->startOfDay();
                // diffInDays($asOf → vencimiento): negativo = vencido; 0 = vence hoy.
                $days = (int) $asOf->diffInDays($fechaVencimiento, false);

                $alerts[] = [
                    'document_number' => $documentNumber,
                    'full_name' => $fullName,
                    'position_name' => trim((string) ($row->ficha_position_name ?? '')),
                    'city' => trim((string) ($row->ficha_city ?? '')),
                    'exam_kind' => $examKind,
                    'exam_label' => $definition['label'],
                    'estado' => $estado,
                    'fecha_vencimiento' => $fechaVencimiento,
                    'days' => $days,
                    'days_label' => $this->daysLabel($days),
                ];
            }
        }

        usort($alerts, function (array $left, array $right): int {
            return [$left['document_number'], $this->examKindOrder($left['exam_kind'])]
                <=> [$right['document_number'], $this->examKindOrder($right['exam_kind'])];
        });

        return $alerts;
    }

    /**
     * Agrupa por cédula: una fila por empleado con sus dos exámenes (null si no está en alerta).
     *
     * @param  list<array{
     *     document_number: string,
     *     full_name: string,
     *     position_name: string,
     *     city: string,
     *     exam_kind: string,
     *     exam_label: string,
     *     estado: string,
     *     fecha_vencimiento: Carbon,
     *     days: int,
     *     days_label: string,
     * }>  $alerts
     * @return array{
     *     employees: list<array{
     *         document_number: string,
     *         full_name: string,
     *         position_name: string,
     *         city: string,
     *         psicofisico: array<string, mixed>|null,
     *         psicosensometrico: array<string, mixed>|null,
     *         worst_state: string,
     *         earliest_vencimiento: Carbon,
     *     }>,
     *     vencidos: list<array<string, mixed>>,
     *     por_vencer: list<array<string, mixed>>,
     *     employees_count: int,
     *     alerts_count: int,
     *     vencidos_count: int,
     *     vencera_count: int,
     * }
     */
    public function groupEmployees(array $alerts): array
    {
        $byDocument = [];

        foreach ($alerts as $alert) {
            $documentNumber = $alert['document_number'];

            $byDocument[$documentNumber] ??= [
                'document_number' => $documentNumber,
                'full_name' => $alert['full_name'],
                'position_name' => $alert['position_name'],
                'city' => $alert['city'],
                'psicofisico' => null,
                'psicosensometrico' => null,
                'worst_state' => MtSt04Registro::ESTADO_VENCERA,
                'earliest_vencimiento' => $alert['fecha_vencimiento'],
            ];

            $employee = &$byDocument[$documentNumber];
            $employee[$alert['exam_kind']] = $alert;

            if ($alert['estado'] === MtSt04Registro::ESTADO_VENCIDO) {
                $employee['worst_state'] = MtSt04Registro::ESTADO_VENCIDO;
            }

            if ($alert['fecha_vencimiento']->lt($employee['earliest_vencimiento'])) {
                $employee['earliest_vencimiento'] = $alert['fecha_vencimiento'];
            }

            unset($employee);
        }

        $employees = array_values($byDocument);

        // Vencidos primero; dentro de cada grupo, por vencimiento más próximo y luego nombre.
        usort($employees, function (array $left, array $right): int {
            $leftRank = $left['worst_state'] === MtSt04Registro::ESTADO_VENCIDO ? 0 : 1;
            $rightRank = $right['worst_state'] === MtSt04Registro::ESTADO_VENCIDO ? 0 : 1;

            return [$leftRank, $left['earliest_vencimiento']->toDateString(), $left['full_name']]
                <=> [$rightRank, $right['earliest_vencimiento']->toDateString(), $right['full_name']];
        });

        $vencidos = array_values(array_filter(
            $employees,
            fn (array $employee): bool => $employee['worst_state'] === MtSt04Registro::ESTADO_VENCIDO,
        ));

        $porVencer = array_values(array_filter(
            $employees,
            fn (array $employee): bool => $employee['worst_state'] !== MtSt04Registro::ESTADO_VENCIDO,
        ));

        return [
            'employees' => $employees,
            'vencidos' => $vencidos,
            'por_vencer' => $porVencer,
            'employees_count' => count($employees),
            'alerts_count' => count($alerts),
            'vencidos_count' => count($vencidos),
            'vencera_count' => count($porVencer),
        ];
    }

    /**
     * Hash del conjunto de alertas: cédula + tipo de examen + estado + fecha de vencimiento.
     * Excluye días, nombre, cargo, ciudad y demás datos que no alteran el listado.
     *
     * @param  list<array<string, mixed>>  $alerts
     */
    public function snapshotHash(array $alerts): string
    {
        $normalized = array_map(fn (array $alert): array => [
            'document_number' => (string) $alert['document_number'],
            'exam_kind' => (string) $alert['exam_kind'],
            'estado' => (string) $alert['estado'],
            'fecha_vencimiento' => $alert['fecha_vencimiento'] instanceof Carbon
                ? $alert['fecha_vencimiento']->toDateString()
                : (string) $alert['fecha_vencimiento'],
        ], $alerts);

        usort($normalized, function (array $left, array $right): int {
            return [$left['document_number'], $this->examKindOrder($left['exam_kind'])]
                <=> [$right['document_number'], $this->examKindOrder($right['exam_kind'])];
        });

        return hash('sha256', (string) json_encode($normalized));
    }

    public function lastSnapshot(): ?MtSt04VencimientosDigestSnapshot
    {
        return MtSt04VencimientosDigestSnapshot::query()
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Evalúa y, si corresponde, envía el digest.
     *
     * @return array{
     *     sent: bool,
     *     reason: string,
     *     employees: int,
     *     alerts: int,
     *     vencidos: int,
     *     vencera: int,
     *     truncated: bool,
     *     would_send: bool,
     *     changed: bool,
     * }
     */
    public function sendDigest(Carbon $asOf, bool $dryRun = false, bool $force = false): array
    {
        $asOf = $asOf->copy()->startOfDay();
        $alerts = $this->collectAlerts($asOf);
        $grouped = $this->groupEmployees($alerts);
        $hash = $this->snapshotHash($alerts);
        $last = $this->lastSnapshot();
        $changed = $last === null || $last->snapshot_hash !== $hash;

        $vencidosCount = $grouped['vencidos_count'];
        $venceraCount = $grouped['vencera_count'];
        $truncated = $grouped['employees_count'] > self::MAX_EMAIL_EMPLOYEES;

        $result = [
            'sent' => false,
            'reason' => MtSt04VencimientosDigestSnapshot::REASON_UNCHANGED,
            'employees' => $grouped['employees_count'],
            'alerts' => $grouped['alerts_count'],
            'vencidos' => $vencidosCount,
            'vencera' => $venceraCount,
            'truncated' => $truncated,
            'would_send' => false,
            'changed' => $changed,
        ];

        // Lista vacía: nunca envía. Si el hash cambió, deja constancia para que la próxima alerta dispare.
        if ($grouped['employees_count'] === 0) {
            $result['reason'] = MtSt04VencimientosDigestSnapshot::REASON_EMPTY;

            if (! $dryRun && $changed) {
                $this->persistSnapshot($hash, $grouped, sent: false, recipientsCount: null, reason: MtSt04VencimientosDigestSnapshot::REASON_EMPTY);
            }

            return $result;
        }

        if (! $changed && ! $force) {
            return $result;
        }

        $reason = $force && ! $changed
            ? MtSt04VencimientosDigestSnapshot::REASON_FORCED
            : ($last === null ? MtSt04VencimientosDigestSnapshot::REASON_FIRST : MtSt04VencimientosDigestSnapshot::REASON_CHANGED);

        $result['would_send'] = true;
        $result['reason'] = $reason;

        if ($dryRun) {
            return $result;
        }

        $recipients = $this->notificationConfig->recipientEmails(
            NotificationType::MODULE_GESTION_HUMANA,
            NotificationType::SLUG_MT_ST_04_VENCIMIENTOS,
        );

        $emailEmployees = array_slice($grouped['employees'], 0, self::MAX_EMAIL_EMPLOYEES);

        try {
            Mail::to($recipients)->send(new MtSt04VencimientosDigestMail(
                asOf: $asOf,
                employees: $emailEmployees,
                totalEmployees: $grouped['employees_count'],
                alertsCount: $grouped['alerts_count'],
                vencidosCount: $vencidosCount,
                venceraCount: $venceraCount,
                reason: $reason,
                truncated: $truncated,
                matrizUrl: route('gestion-humana.mt-st-04.matriz', ['ficha_estado' => 'activo']),
            ));
        } catch (Throwable $exception) {
            // Fallo de correo: no se guarda snapshot para que la próxima corrida reintente.
            $this->auditLogService->logEvent(
                eventType: 'notification',
                action: 'send_vencimientos_digest_failed',
                reason: 'mail_failed',
                metadata: [
                    'date' => $asOf->toDateString(),
                    'error' => mb_substr($exception->getMessage(), 0, 200),
                ],
            );

            Log::warning('MT-ST-04: fallo al enviar el digest de vencimientos.', [
                'date' => $asOf->toDateString(),
                'error' => $exception->getMessage(),
            ]);

            $result['would_send'] = false;
            $result['reason'] = MtSt04VencimientosDigestSnapshot::REASON_MAIL_FAILED;

            return $result;
        }

        $this->persistSnapshot($hash, $grouped, sent: true, recipientsCount: count($recipients), reason: $reason);

        $this->auditLogService->logEvent(
            eventType: 'notification',
            action: 'send_vencimientos_digest',
            reason: $reason,
            metadata: [
                'date' => $asOf->toDateString(),
                'reason' => $reason,
                'employees' => $grouped['employees_count'],
                'alerts' => $grouped['alerts_count'],
                'vencidos' => $vencidosCount,
                'vencera' => $venceraCount,
                'recipients_count' => count($recipients),
                'truncated' => $truncated,
            ],
        );

        $result['sent'] = true;

        return $result;
    }

    /**
     * @param  array{employees_count: int, alerts_count: int, vencidos_count: int, vencera_count: int}  $grouped
     */
    private function persistSnapshot(
        string $hash,
        array $grouped,
        bool $sent,
        ?int $recipientsCount,
        string $reason,
    ): void {
        MtSt04VencimientosDigestSnapshot::query()->create([
            'snapshot_hash' => $hash,
            'employees_count' => $grouped['employees_count'],
            'alerts_count' => $grouped['alerts_count'],
            'vencidos_count' => $grouped['vencidos_count'],
            'vencera_count' => $grouped['vencera_count'],
            'sent' => $sent,
            'sent_at' => $sent ? now() : null,
            'recipients_count' => $recipientsCount,
            'reason' => $reason,
        ]);
    }

    /**
     * @return array<string, array{label: string, estado_column: string, vencimiento_column: string}>
     */
    private function examDefinitions(): array
    {
        return [
            self::EXAM_KIND_PSICOFISICO => [
                'label' => 'Psicofísico (armas)',
                'estado_column' => 'estado_1',
                'vencimiento_column' => 'fecha_vencimiento_1',
            ],
            self::EXAM_KIND_PSICOSENSOMETRICO => [
                'label' => 'Psicosensométrico (vial)',
                'estado_column' => 'estado_2',
                'vencimiento_column' => 'fecha_vencimiento_2',
            ],
        ];
    }

    private function examKindOrder(string $examKind): int
    {
        return $examKind === self::EXAM_KIND_PSICOFISICO ? 0 : 1;
    }

    private function daysLabel(int $days): string
    {
        if ($days === 0) {
            return 'vence hoy';
        }

        if ($days < 0) {
            $abs = abs($days);

            return 'hace '.$abs.' '.($abs === 1 ? 'día' : 'días');
        }

        return 'en '.$days.' '.($days === 1 ? 'día' : 'días');
    }
}
