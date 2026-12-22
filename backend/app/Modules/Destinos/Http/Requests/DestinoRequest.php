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
            'imagen_portada' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'quitar_portada' => ['nullable', 'boolean'],
            'nombre' => 'required|string|max:150',
            'pais' => 'required|string|max:100',
            'region' => 'nullable|string|max:100',
            'ciudad' => 'nullable|string|max:100',
            'descripcion' => 'nullable|string',
            'latitud' => 'nullable|numeric|between:-90,90',
            'longitud' => 'nullable|numeric|between:-180,180',
            'estado' => 'required|in:activo,inactivo',
            // Solo un operador activo de la misma empresa que el administrador puede encargarse del destino:
            // una cuenta desactivada no puede iniciar sesión ni gestionarlo.
            'operador_id' => [
                'bail', 'nullable', 'integer', 'min:1', 'max:9223372036854775807',
                Rule::exists('usuarios', 'id')
                    ->where('rol', 'operador_turistico')
                    ->where('estado', 'activo')
                    ->where('organizacion_id', $this->user()?->organizacion_id),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'imagen_portada.image' => __('admin_destinations.cover_valid_image'),
            'imagen_portada.mimes' => __('admin_destinations.cover_valid_format'),
            'imagen_portada.max' => __('admin_destinations.cover_max_size'),
            'operador_id.exists' => __('admin_destinations.operator_unavailable'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['quitar_portada' => $this->boolean('quitar_portada')]);
    }
}
