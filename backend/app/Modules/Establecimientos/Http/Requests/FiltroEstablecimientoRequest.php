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
            'page' => ['sometimes', 'integer', 'min:1'],
            'destino_id' => ['nullable', 'integer', 'min:1'],
            'tipo' => ['nullable', Rule::in(['hotel', 'restaurante', 'transporte', 'agencia', 'otro'])],
            'rango_precio' => ['nullable', Rule::in(['Bajo', 'Medio', 'Alto', 'Lujoso'])],
            'categoria_id' => ['nullable', 'integer', 'min:1'],
            'busqueda' => ['nullable', 'string', 'max:100'],
            'por_pagina' => ['nullable', 'integer', Rule::in([9, 15, 30, 60])],
        ];
    }
}
