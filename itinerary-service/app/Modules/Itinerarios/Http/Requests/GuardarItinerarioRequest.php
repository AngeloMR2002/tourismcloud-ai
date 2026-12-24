<?php

namespace App\Modules\Itinerarios\Http\Requests;

class GuardarItinerarioRequest extends ItinerarioJsonRequest
{
    public function rules(): array
    {
        return [
            'destino_id' => ['required', 'integer', 'min:1'],
            'nombre' => ['required', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'presupuesto_total' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'dias' => ['required', 'integer', 'min:1', 'max:60'],
            'fecha_inicio' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'componer_automaticamente' => ['sometimes', 'boolean:strict'],
        ];
    }
}
