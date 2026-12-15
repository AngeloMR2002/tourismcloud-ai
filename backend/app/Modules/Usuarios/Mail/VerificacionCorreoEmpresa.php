<?php

namespace App\Modules\Usuarios\Mail;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Enlace firmado para confirmar el correo de quien solicita registrar una empresa. */
class VerificacionCorreoEmpresa extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Usuario $administrador, public Organizacion $empresa, public string $enlace) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('company_registration.mail.verify_subject'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'correos.verificacion-correo-empresa');
    }
}
