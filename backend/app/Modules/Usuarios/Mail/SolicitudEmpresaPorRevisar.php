<?php

namespace App\Modules\Usuarios\Mail;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Aviso a la plataforma: una solicitud con el correo confirmado espera revisión. */
class SolicitudEmpresaPorRevisar extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Organizacion $empresa, public Usuario $administrador) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('company_registration.mail.review_subject', ['company' => $this->empresa->nombre]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'correos.solicitud-empresa-por-revisar');
    }
}
