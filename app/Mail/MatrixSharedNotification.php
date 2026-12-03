<?php

namespace App\Mail;

use App\Models\Matrices\Matrix;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso a un usuario cuando le comparten una matriz.
 *
 * Solo se envía al crear el acceso (no al actualizar sus permisos) y nunca
 * para otorgamientos por área: un correo masivo por área sería ruido.
 */
class MatrixSharedNotification extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Matrix $matrix,
        public User $recipient,
        public string $sharedBy,
        public string $module,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Te compartieron la matriz '.$this->matrix->name,
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.matrices.shared',
            with: [
                'matrix' => $this->matrix,
                'recipient' => $this->recipient,
                'sharedBy' => $this->sharedBy,
                'url' => route('matrices.submissions.index', [
                    'module' => $this->module,
                    'matrix' => $this->matrix->id,
                ]),
            ],
        );
    }
}
