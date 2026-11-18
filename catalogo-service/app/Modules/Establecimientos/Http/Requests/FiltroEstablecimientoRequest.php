<?php

namespace App\Modules\Establecimientos\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiltroEstablecimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'destino_id' => ['nullable', 'integer', 'min:1', 'max:9223372036854775807'],
            'categoria_id' => ['nullable', 'integer', 'min:1', 'max:9223372036854775807'],
            'tipo' => ['nullable', Rule::in(['hotel', 'restaurante', 'transporte', 'agencia', 'otro'])],
            'rango_precio' => ['nullable', Rule::in(['Bajo', 'Medio', 'Alto', 'Lujoso'])],
            'busqueda' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', Rule::in([9, 15, 30, 60])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
