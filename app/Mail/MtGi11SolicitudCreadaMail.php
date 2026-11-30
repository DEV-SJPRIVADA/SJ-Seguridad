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
 * Aviso a Calidad cuando se registra una solicitud MT-GI-11.
 *
 * No depende del tipo de solicitud: se envía en cualquier alta
 * (creación, actualización, eliminación, estandarización…).
 */
class MtGi11SolicitudCreadaMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public MtGi11Solicitud $solicitud)
    {
        $this->solicitud->loadMissing(['proceso', 'tipoDocumento', 'tipoSolicitud', 'cargoResponsable', 'estado', 'creator']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Nueva solicitud MT-GI-11 '.$this->solicitud->consecutivo.' — '.$this->solicitud->nombre_documento,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.calidad.mt-gi-11-solicitud-creada',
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
