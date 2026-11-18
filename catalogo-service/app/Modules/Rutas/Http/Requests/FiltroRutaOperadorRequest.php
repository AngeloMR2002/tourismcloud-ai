<?php

namespace App\Modules\Rutas\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiltroRutaOperadorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'destino_id' => ['bail', 'nullable', 'integer', 'min:1', 'max:9223372036854775807', 'exists:destinos,id'],
            'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            'buscar' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['bail', 'nullable', 'integer', Rule::in([10, 20, 30, 60])],
        ];
    }
}
