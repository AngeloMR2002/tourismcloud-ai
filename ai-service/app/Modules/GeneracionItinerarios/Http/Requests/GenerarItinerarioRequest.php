<?php

namespace App\Modules\GeneracionItinerarios\Http\Requests;

use App\Modules\GeneracionItinerarios\Services\InterpretadorIndicaciones;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

final class GenerarItinerarioRequest extends FormRequest
{
    public function validationData(): array
    {
        if (! $this->isJson()) {
            throw ValidationException::withMessages(['cuerpo' => 'Envía la solicitud como JSON.']);
        }

        return $this->json()->all();
    }

    public function rules(): array
    {
        $indicaciones = $this->input('indicaciones');

        return array_replace(self::reglas(is_string($indicaciones) && trim($indicaciones) !== ''), [
            'presupuesto_maximo' => ['missing'],
            'jornada_preferida' => ['missing'],
            'max_visitas_por_dia' => ['missing'],
        ]);
    }

    /**
     * Valida los datos después de interpretar las indicaciones. Si faltan las fechas, el texto no las tenía o no
     * eran inequívocas (por ejemplo, sin el año): el mensaje lo explica.
     */
    public static function validarResuelta(array $datos): array
    {
        $reglas = new self;
        $mensajes = [
            'fecha_inicio.required' => 'Indica la fecha de inicio con el año (por ejemplo, «24 de diciembre de 2026») o elígela en el formulario.',
            'fecha_fin.required' => 'Indica la fecha de finalización con el año o la duración del viaje en días, o elígela en el formulario.',
        ] + $reglas->messages();
        $validador = \Illuminate\Support\Facades\Validator::make($datos, self::reglas(false), $mensajes);
        $validador->after($reglas->after());

        return $validador->validate();
    }

    private static function reglas(bool $interpretar): array
    {
        $presencia = $interpretar ? 'sometimes' : 'required';

        return [
            'destino_id' => ['bail', $presencia, 'required', 'integer:strict', 'min:1'],
            // Portal de la empresa desde el que planifica el turista: la propuesta solo usa su catálogo.
            'organizacion_id' => ['bail', 'sometimes', 'nullable', 'integer:strict', 'min:1', 'max:9223372036854775807'],
            'fecha_inicio' => ['bail', $presencia, 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'fecha_fin' => ['bail', $presencia, 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'presupuesto_maximo' => ['bail', 'sometimes', 'required', 'numeric', 'min:0', 'max:99999999.99', 'regex:/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/'],
            'categorias_interes' => ['bail', 'sometimes', 'array', 'list'],
            'categorias_interes.*' => ['bail', 'required', 'integer:strict', 'min:1', 'distinct:strict'],
            'jornada_preferida' => ['bail', 'sometimes', 'required', 'string', Rule::in(['manana', 'tarde', 'completa'])],
            // Solo lo aporta la interpretación de las indicaciones; el formulario no lo envía.
            'max_visitas_por_dia' => ['bail', 'sometimes', 'integer:strict', 'min:1', 'max:'.InterpretadorIndicaciones::MAX_VISITAS_POR_DIA],
            'indicaciones' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validador): void {
                if ($validador->errors()->hasAny(['fecha_inicio', 'fecha_fin'])
                    || ! isset($validador->getData()['fecha_inicio'], $validador->getData()['fecha_fin'])) {
                    return;
                }

                $zona = new DateTimeZone('UTC');
                $inicio = new DateTimeImmutable($validador->getData()['fecha_inicio'], $zona);
                $fin = new DateTimeImmutable($validador->getData()['fecha_fin'], $zona);

                if ($fin < $inicio) {
                    $validador->errors()->add('fecha_fin', 'La fecha de finalización debe ser igual o posterior a la fecha de inicio.');
                } elseif ($inicio->diff($fin)->days >= 60) {
                    $validador->errors()->add('fecha_fin', 'El viaje puede abarcar como máximo 60 días, incluyendo las fechas de inicio y finalización.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'destino_id.required' => 'Selecciona un destino.',
            'destino_id.integer' => 'El identificador del destino debe ser un entero positivo.',
            'destino_id.min' => 'El identificador del destino debe ser un entero positivo.',
            'fecha_inicio.required' => 'Indica la fecha de inicio.',
            'fecha_inicio.date_format' => 'La fecha de inicio debe ser una fecha válida con formato AAAA-MM-DD.',
            'fecha_inicio.after_or_equal' => 'La fecha de inicio debe pertenecer al año 0001 o a un año posterior.',
            'fecha_fin.required' => 'Indica la fecha de finalización.',
            'fecha_fin.date_format' => 'La fecha de finalización debe ser una fecha válida con formato AAAA-MM-DD.',
            'fecha_fin.after_or_equal' => 'La fecha de finalización debe pertenecer al año 0001 o a un año posterior.',
            'presupuesto_maximo.required' => 'Indica un importe cuando incluyas el presupuesto máximo.',
            'presupuesto_maximo.numeric' => 'El presupuesto máximo debe ser un importe numérico.',
            'presupuesto_maximo.min' => 'El presupuesto máximo debe ser mayor o igual a cero.',
            'presupuesto_maximo.max' => 'El presupuesto máximo no puede superar 99 999 999.99 PEN.',
            'presupuesto_maximo.regex' => 'Escribe el presupuesto máximo con hasta dos decimales y usa un punto como separador decimal.',
            'categorias_interes.array' => 'Las categorías de interés deben enviarse como una lista de identificadores.',
            'categorias_interes.list' => 'Las categorías de interés deben enviarse como una lista de identificadores.',
            'categorias_interes.*.required' => 'Indica el identificador de la categoría de interés.',
            'categorias_interes.*.integer' => 'Cada identificador de categoría debe ser un entero positivo.',
            'categorias_interes.*.min' => 'Cada identificador de categoría debe ser un entero positivo.',
            'categorias_interes.*.distinct' => 'Cada categoría de interés debe aparecer una sola vez.',
            'jornada_preferida.required' => 'Selecciona una jornada cuando incluyas la jornada preferida.',
            'jornada_preferida.string' => 'La jornada preferida debe ser manana, tarde o completa.',
            'jornada_preferida.in' => 'La jornada preferida debe ser manana, tarde o completa.',
            'max_visitas_por_dia.missing' => 'El máximo de visitas por día se indica en las indicaciones, no como campo.',
            'max_visitas_por_dia.integer' => 'El máximo de visitas por día debe ser un número entero.',
            'max_visitas_por_dia.min' => 'El máximo de visitas por día debe ser al menos 1.',
            'max_visitas_por_dia.max' => 'El máximo de visitas por día no puede superar '.InterpretadorIndicaciones::MAX_VISITAS_POR_DIA.'.',
            'indicaciones.string' => 'Las indicaciones deben ser un texto.',
            'indicaciones.max' => 'Las indicaciones pueden contener hasta 2000 caracteres.',
        ];
    }
}
