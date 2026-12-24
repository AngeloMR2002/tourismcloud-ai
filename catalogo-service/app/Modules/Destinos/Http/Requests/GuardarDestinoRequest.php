<?php

namespace App\Modules\Destinos\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GuardarDestinoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $presencia = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];

        return [
            'nombre' => [...$presencia, 'string', 'max:150'],
            'pais' => [...$presencia, 'string', 'max:100'],
            'region' => ['sometimes', 'nullable', 'string', 'max:100'],
            'ciudad' => ['sometimes', 'nullable', 'string', 'max:100'],
            'descripcion' => ['sometimes', 'nullable', 'string'],
            'latitud' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'estado' => [...$presencia, 'in:activo,inactivo'],
            'operador_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:9223372036854775807'],
            'organizacion_id' => ['prohibited'],
            'portada_carga' => ['sometimes', 'nullable', 'uuid'],
            'quitar_portada' => $this->isMethod('PATCH') ? ['sometimes', 'boolean'] : ['prohibited'],
        ];
    }
}
