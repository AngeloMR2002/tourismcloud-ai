<?php

namespace App\Modules\Itinerarios\Http\Requests;

final class EnviarItinerarioRequest extends ItinerarioJsonRequest
{
    public function rules(): array
    {
        return [
            // Teléfono o WhatsApp opcional para que la agencia contacte al turista: dígitos, espacios, +, - y paréntesis.
            'contacto_telefono' => ['present', 'nullable', 'string', 'max:20', 'regex:/\A\+?[0-9][0-9 ()-]{5,18}\z/'],
        ];
    }

    public function telefono(): ?string
    {
        $telefono = $this->validated('contacto_telefono');

        return $telefono === null ? null : preg_replace('/\s+/', ' ', trim($telefono));
    }
}
