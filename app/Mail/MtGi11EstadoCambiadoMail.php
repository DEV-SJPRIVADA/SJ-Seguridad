<?php

namespace App\Mail;

use App\Models\Calidad\MtGi11Solicitud;
use App\Support\DisplayDate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso al solicitante cuando Calidad cambia el estado de su solicitud MT-GI-11.
 *
 * Solo se envía por cambio de estado (no en ediciones de otros campos).
 */
class MtGi11EstadoCambiadoMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public MtGi11Solicitud $solicitud,
        public string $estadoAnterior,
        public string $estadoNuevo,
    ) {
        $this->solicitud->loadMissing(['proceso', 'tipoDocumento', 'tipoSolicitud', 'estado', 'creator']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Solicitud MT-GI-11 '.$this->solicitud->consecutivo.': '.$this->estadoNuevo,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.calidad.mt-gi-11-estado-cambiado',
            with: [
                'fechaSolicitud' => DisplayDate::date($this->solicitud->fecha_solicitud),
                'url' => route('calidad.mt-gi-11.matriz.show', $this->solicitud),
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
}
