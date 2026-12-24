<?php

namespace App\Modules\Itinerarios\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

abstract class ItinerarioJsonRequest extends FormRequest
{
    public function validationData(): array
    {
        try {
            $datos = $this->isJson()
                ? json_decode($this->getContent(), false, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING)
                : null;
        } catch (JsonException) {
            $datos = null;
        }

        if (! $datos instanceof stdClass) {
            throw ValidationException::withMessages(['cuerpo' => 'Se requiere un objeto JSON.']);
        }

        return get_object_vars($datos);
    }
}
