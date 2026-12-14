<?php

namespace App\Modules\Destinos\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DestinoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Permitimos la validación (luego el middleware auth protege la ruta)
    }

    public function rules(): array
    {
        return [
            'nombre' => 'required|string|max:150',
            'pais' => 'required|string|max:100',
            'region' => 'nullable|string|max:100',
            'ciudad' => 'nullable|string|max:100',
            'descripcion' => 'nullable|string',
            'latitud' => 'nullable|numeric|between:-90,90',
            'longitud' => 'nullable|numeric|between:-180,180',
            'estado' => 'required|in:activo,inactivo',
            // Solo un operador de la misma empresa que el administrador puede encargarse del destino.
            'operador_id' => [
                'bail', 'nullable', 'integer', 'min:1', 'max:9223372036854775807',
                Rule::exists('usuarios', 'id')
                    ->where('rol', 'operador_turistico')
                    ->where('organizacion_id', $this->user()?->organizacion_id),
            ],
        ];
    }
}
