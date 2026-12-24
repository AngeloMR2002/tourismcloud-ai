<?php

namespace App\Modules\Usuarios\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Código de 6 dígitos para recuperar la contraseña. */
class CodigoRecuperacion extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $codigo) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('auth.reset_email_subject'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'correos.codigo-recuperacion');
    }
}
