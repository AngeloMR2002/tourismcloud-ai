<?php

namespace App\Modules\Preferencias\Http\Requests;

use App\Http\Middleware\AutenticarIdentidadFirmada;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

class GuardarPreferenciaRequest extends FormRequest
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

    public function rules(): array
    {
        $identidad = $this->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
        $horaFin = ['nullable', 'date_format:H:i'];

        if ($this->json('hora_inicio_preferida') !== null) {
            $horaFin[] = 'after:hora_inicio_preferida';
        }

        return [
            'turista_id' => $identidad->rol === 'administrador_plataforma'
                ? ['bail', 'required', 'integer', 'min:1']
                : ['exclude'],
            'presupuesto_max' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'dias_disponibles' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'hora_inicio_preferida' => ['nullable', 'date_format:H:i'],
            'hora_fin_preferida' => $horaFin,
            'categorias' => ['nullable', 'array', 'list'],
            'categorias.*' => ['bail', 'required', 'integer', 'min:1', 'distinct'],
        ];
    }
}
