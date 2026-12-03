<?php

namespace App\Mail;

use App\Services\GestionHumana\MtSt04VencimientosNotificationService;
use App\Support\DisplayDate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/**
 * Correo del digest MT-ST-04: una fila por empleado con exámenes en VENCERA/VENCIDO.
 * Envío síncrono en V1 (sin ShouldQueue); el servicio captura los fallos.
 */
class MtSt04VencimientosDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<array{
     *     document_number: string,
     *     full_name: string,
     *     position_name: string,
     *     city: string,
     *     psicofisico: array<string, mixed>|null,
     *     psicosensometrico: array<string, mixed>|null,
     *     worst_state: string,
     *     earliest_vencimiento: Carbon,
     * }>  $employees
     */
    public function __construct(
        public Carbon $asOf,
        public array $employees,
        public int $totalEmployees,
        public int $alertsCount,
        public int $vencidosCount,
        public int $venceraCount,
        public string $reason,
        public bool $truncated,
        public string $matrizUrl,
    ) {}

    public function envelope(): Envelope
    {
        $count = $this->totalEmployees;
        $dateLabel = DisplayDate::date($this->asOf);

        return new Envelope(
            subject: '['.config('app.name')."] MT-ST-04 — {$count} empleados con exámenes VENCERA/VENCIDO ({$dateLabel})",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.gestion_humana.mt-st-04-vencimientos-digest',
            with: [
                'asOf' => $this->asOf,
                'employees' => $this->employees,
                'totalEmployees' => $this->totalEmployees,
                'alertsCount' => $this->alertsCount,
                'vencidosCount' => $this->vencidosCount,
                'venceraCount' => $this->venceraCount,
                'reason' => $this->reason,
                'reasonLabel' => $this->reasonLabel($this->reason),
                'truncated' => $this->truncated,
                'maxEmailEmployees' => MtSt04VencimientosNotificationService::MAX_EMAIL_EMPLOYEES,
                'matrizUrl' => $this->matrizUrl,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }

    private function reasonLabel(string $reason): string
    {
        return match ($reason) {
            'first' => 'primer envío con alertas',
            'changed' => 'cambió el listado de alertas',
            'forced' => 'reenvío forzado',
            default => $reason,
        };
    }
}
