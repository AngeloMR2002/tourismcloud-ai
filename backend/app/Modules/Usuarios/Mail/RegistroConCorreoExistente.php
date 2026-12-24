<?php

namespace App\Modules\Usuarios\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Aviso al dueño de un correo ya registrado: sin revelar a quien registra que la cuenta existe. */
class RegistroConCorreoExistente extends Mailable
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('company_registration.mail.existing_subject'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'correos.registro-con-correo-existente');
    }
}
