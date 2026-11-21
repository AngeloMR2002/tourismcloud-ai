<?php

namespace App\Modules\Itinerarios\Http\Requests;

use Illuminate\Validation\Rule;

class GuardarItemRequest extends ItinerarioJsonRequest
{
    public function rules(): array
    {
        $reglas = [
            'itinerario_dia_id' => ['required', 'integer', 'min:1'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'hora_fin' => ['required', 'date_format:H:i', 'after:hora_inicio'],
            'costo_estimado' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ];

        if ($this->isMethod('POST')) {
            $reglas['entidad_tipo'] = ['required', Rule::in(['atractivo', 'actividad', 'establecimiento'])];
            $reglas['entidad_id'] = ['required', 'integer', 'min:1'];
        }

        return $reglas;
    }
}
