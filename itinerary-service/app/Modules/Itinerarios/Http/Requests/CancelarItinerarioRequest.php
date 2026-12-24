<?php

namespace App\Modules\Itinerarios\Http\Requests;

final class CancelarItinerarioRequest extends ItinerarioJsonRequest
{
    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }
}
