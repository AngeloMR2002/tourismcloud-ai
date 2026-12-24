<?php

namespace App\Modules\Itinerarios\Http\Requests;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class AceptarPropuestaRequest extends ItinerarioJsonRequest
{
    public function validationData(): array
    {
        parent::validationData();

        return $this->json()->all();
    }

    public function rules(): array
    {
        return [
            'propuesta_id' => ['required', 'uuid'],
            'destino_id' => ['required', 'integer', 'min:1'],
            'nombre' => ['required', 'string', 'max:150'],
            'presupuesto_maximo_aplicado' => ['present', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'dias' => ['required', 'array', 'list', 'max:60'],
            'dias.*' => ['required', 'array:fecha,items'],
            'dias.*.fecha' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'dias.*.items' => ['present', 'array', 'list', 'max:60'],
            'dias.*.items.*' => ['required', 'array:entidad_tipo,entidad_id,hora_inicio,hora_fin,costo_estimado'],
            'dias.*.items.*.entidad_tipo' => ['required', Rule::in(['atractivo', 'actividad', 'establecimiento'])],
            'dias.*.items.*.entidad_id' => ['required', 'integer', 'min:1'],
            'dias.*.items.*.hora_inicio' => ['required', 'date_format:H:i'],
            'dias.*.items.*.hora_fin' => ['required', 'date_format:H:i', 'after:dias.*.items.*.hora_inicio'],
            'dias.*.items.*.costo_estimado' => ['present', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && ! array_filter(array_column($validator->getData()['dias'], 'items'))) {
                    $validator->errors()->add('dias', 'La propuesta debe contener al menos una visita.');
                }
            },
        ];
    }
}
