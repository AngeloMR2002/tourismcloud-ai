<?php

namespace App\Modules\Itinerarios\Mail;

use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Aviso al personal de la empresa: un turista envió su viaje. */
class ViajeEnviado extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Usuario $destinatario,
        public string $turista,
        public string $plan,
        public string $destino,
        public string $inicio,
        public string $fin,
        public string $enlace,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('trips.mail.sent_subject', ['destination' => $this->destino]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'itinerarios::correos.viaje-enviado');
    }
}
