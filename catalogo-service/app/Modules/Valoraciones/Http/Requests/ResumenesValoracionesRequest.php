<?php

namespace App\Modules\Valoraciones\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ResumenesValoracionesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tipo' => ['required', 'string', 'in:atractivo,establecimiento'],
            'ids' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'ids.*' => ['bail', 'required', 'integer', 'min:1', 'max:9223372036854775807', 'distinct'],
        ];
    }
}
