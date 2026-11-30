<?php

namespace App\Services\Calidad;

use App\Mail\MtGi11EstadoCambiadoMail;
use App\Mail\MtGi11SolicitudCreadaMail;
use App\Models\Calidad\MtGi11Solicitud;
use App\Services\Notifications\NotificationConfigService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Correos del tablero MT-GI-11.
 *
 * - Alta: avisa a los correos configurados en Admin → Notificaciones
 *   (`calidad` / `mt_gi_11_solicitud_creada`), sin importar el tipo de solicitud.
 * - Cambio de estado: avisa solo al solicitante (autor del registro).
 *
 * Los fallos de envío se registran en el log y no interrumpen la operación.
 */
final class MtGi11NotificationService
{
    private const MODULE = 'calidad';

    private const SLUG_SOLICITUD_CREADA = 'mt_gi_11_solicitud_creada';

    public function __construct(
        private readonly NotificationConfigService $notificationConfig,
    ) {}

    /**
     * Aviso a Calidad cuando se registra una solicitud (cualquier tipo).
     */
    public function notifySolicitudCreada(MtGi11Solicitud $solicitud): void
    {
        $recipients = $this->notificationConfig->recipientEmails(self::MODULE, self::SLUG_SOLICITUD_CREADA);

        if ($recipients === []) {
            return;
        }

        try {
            Mail::to($recipients)->send(new MtGi11SolicitudCreadaMail($solicitud));
        } catch (\Throwable $exception) {
            Log::warning('No se pudo enviar el correo de nueva solicitud MT-GI-11.', [
                'solicitud_id' => (int) $solicitud->id,
                'consecutivo' => (string) $solicitud->consecutivo,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Aviso al solicitante cuando el estado de la solicitud cambia.
     *
     * `$estadoAnterior` y `$estadoNuevo` llegan ya como etiquetas legibles.
     */
    public function notifyEstadoCambiado(MtGi11Solicitud $solicitud, string $estadoAnterior, string $estadoNuevo): void
    {
        $solicitud->loadMissing('creator');

        $email = trim((string) ($solicitud->creator?->email ?? ''));

        // Sin correo del solicitante no hay a quién avisar.
        if ($email === '') {
            return;
        }

        try {
            Mail::to($email)->send(new MtGi11EstadoCambiadoMail($solicitud, $estadoAnterior, $estadoNuevo));
        } catch (\Throwable $exception) {
            Log::warning('No se pudo enviar el correo de cambio de estado MT-GI-11.', [
                'solicitud_id' => (int) $solicitud->id,
                'consecutivo' => (string) $solicitud->consecutivo,
                'recipient' => $email,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
