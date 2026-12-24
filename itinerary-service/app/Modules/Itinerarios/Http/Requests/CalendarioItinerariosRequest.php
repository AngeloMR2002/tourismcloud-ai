<?php

namespace App\Modules\Itinerarios\Http\Requests;

use App\Modules\Itinerarios\Services\EnviosItinerarios;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class CalendarioItinerariosRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'desde' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde', 'before_or_equal:2999-12-31'],
            'con_visitas' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $dias = CarbonImmutable::parse($this->input('desde'))->diffInDays(CarbonImmutable::parse($this->input('hasta'))) + 1;
                $maximo = $this->boolean('con_visitas') ? EnviosItinerarios::DIAS_MAXIMOS_CON_VISITAS : EnviosItinerarios::DIAS_MAXIMOS_CALENDARIO;
                if ($dias > $maximo) {
                    $validator->errors()->add('hasta', "El rango no puede superar {$maximo} días.");
                }
            },
        ];
    }
}
