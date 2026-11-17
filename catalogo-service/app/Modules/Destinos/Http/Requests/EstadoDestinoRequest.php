<?php

namespace App\Modules\Destinos\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EstadoDestinoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['estado' => ['required', 'in:activo,inactivo']];
    }
}
