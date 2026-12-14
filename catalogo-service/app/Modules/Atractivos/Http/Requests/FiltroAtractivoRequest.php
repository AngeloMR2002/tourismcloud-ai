<?php

namespace App\Modules\Atractivos\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiltroAtractivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Portal de una empresa: muestra solo su catálogo; un recurso de otra empresa responde 404.
            'organizacion_id' => ['sometimes', 'integer', 'min:1', 'max:9223372036854775807'],
            'destino_id' => ['nullable', 'integer', 'min:1', 'max:9223372036854775807'],
            'categoria_id' => ['nullable', 'integer', 'min:1', 'max:9223372036854775807'],
            'busqueda' => ['nullable', 'string', 'max:100'],
            'costo_min' => ['nullable', 'numeric', 'min:0'],
            'costo_max' => ['nullable', 'numeric', 'min:0', Rule::when($this->filled('costo_min'), 'gte:costo_min')],
            'duracion_min' => ['nullable', 'integer', 'min:0', 'max:14400'],
            'duracion_max' => ['nullable', 'integer', 'min:1', 'max:14400', Rule::when($this->filled('duracion_min'), 'gte:duracion_min')],
            'por_pagina' => ['nullable', 'integer', Rule::in([9, 15, 30, 60])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
