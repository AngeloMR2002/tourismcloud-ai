<?php

namespace App\Modules\Itinerarios\Mail;

use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Aviso al turista: la empresa canceló su viaje enviado, con el motivo. */
class ViajeCancelado extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Usuario $turista,
        public string $empresa,
        public string $plan,
        public string $motivo,
        public string $enlace,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('trips.mail.cancelled_subject', ['company' => $this->empresa]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'itinerarios::correos.viaje-cancelado');
    }
}
