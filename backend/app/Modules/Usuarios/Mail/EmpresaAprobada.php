<?php

namespace App\Modules\Usuarios\Mail;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Aviso al administrador de la empresa: su portal ya está activo. */
class EmpresaAprobada extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Organizacion $empresa, public Usuario $administrador) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('company_registration.mail.approved_subject'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'correos.empresa-aprobada');
    }
}
