<?php

namespace App\Modules\Actividades\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ActividadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'confirmar_horarios' => ['sometimes', 'boolean'],
            'horarios' => ['sometimes', 'array:lunes,martes,miercoles,jueves,viernes,sabado,domingo'],
            'horarios.*' => ['nullable', 'array:abre,cierra'],
            'horarios.*.abre' => ['nullable', 'date_format:H:i'],
            'horarios.*.cierra' => ['nullable', 'date_format:H:i'],
            'destino_id' => ['bail', 'required', 'integer', 'min:1'],
            'nombre' => ['required', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'costo' => [
                'required',
                'regex:/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/D',
            ],
            'duracion_estimada_min' => ['nullable', 'integer', 'min:1', 'max:14400'],
            'categorias' => ['nullable', 'array'],
            'categorias.*' => ['integer', 'min:1', 'distinct'],
            'latitud' => ['nullable', 'required_with:longitud', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'required_with:latitud', 'numeric', 'between:-180,180'],
            'imagen_portada' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'quitar_portada' => ['nullable', 'boolean'],
            'estado' => ['required', Rule::in(['activo', 'inactivo'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'destino_id.required' => __('operator.destination_required'),
            'destino_id.exists' => __('operator.destination_not_found'),
            'nombre.required' => __('operator.activity_name_required'),
            'nombre.max' => __('operator.activity_name_max'),
            'costo.required' => __('operator.cost_required'),
            'costo.min' => __('operator.cost_nonnegative'),
            'duracion_estimada_min.min' => __('operator.duration_minimum'),
            'latitud.between' => __('operator.latitude_range'),
            'longitud.between' => __('operator.longitude_range'),
            'latitud.required_with' => __('operator.coordinates_together'),
            'longitud.required_with' => __('operator.coordinates_together'),
            'imagen_portada.image' => __('operator.cover_valid_image'),
            'imagen_portada.mimes' => __('operator.cover_valid_format'),
            'imagen_portada.max' => __('operator.cover_max_size'),
            'estado.in' => __('operator.status_valid'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator): void {
            $horarios = $this->input('horarios', []);
            if (! is_array($horarios)) {
                return;
            }
            foreach ($horarios as $dia => $horas) {
                if (! is_array($horas)) {
                    continue;
                }
                $abre = $horas['abre'] ?? null;
                $cierra = $horas['cierra'] ?? null;
                if (($abre || $cierra) && (! is_string($abre) || $abre === '' || ! is_string($cierra) || $cierra === '' || $cierra <= $abre)) {
                    $validator->errors()->add('horarios.'.$dia, __('operator.hours_invalid'));
                }
            }
        });
    }
}
