<?php

namespace App\Modules\Actividades\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

final class FiltroOperadorActividadRequest extends FormRequest
{
    /** La identidad y el rol deben verificarse mediante los middleware de la ruta. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<array-key, mixed> */
    public function validationData(): array
    {
        return $this->query->all();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'buscar' => ['bail', 'nullable', 'string', 'max:100'],
            'destino_id' => [
                'bail',
                'nullable',
                $this->decimalPositivoHasta('9223372036854775807'),
                'exists:pgsql.destinos,id',
            ],
            'estado' => ['bail', 'nullable', 'string', Rule::in(['activo', 'inactivo'])],
            'page' => [
                'bail',
                'sometimes',
                'required',
                $this->decimalPositivoHasta((string) intdiv(PHP_INT_MAX, 15)),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff(array_keys($this->validationData()), array_keys($this->rules())) !== []) {
                $validator->errors()->add('filtros', 'La consulta contiene parámetros no permitidos.');
            }
        });
    }

    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(new JsonResponse([
            'error' => [
                'codigo' => 'filtros_invalidos',
                'mensaje' => 'Los filtros de la consulta no son válidos.',
                'campos' => $validator->errors()->toArray(),
            ],
        ], 422));
    }

    /** Compara cadenas decimales sin convertirlas a int ni float. */
    private function decimalPositivoHasta(string $maximo): Closure
    {
        return static function (string $atributo, mixed $valor, Closure $fallar) use ($maximo): void {
            if (is_int($valor)) {
                $valor = (string) $valor;
            }

            if (! is_string($valor) || preg_match('/\A[1-9][0-9]{0,18}\z/D', $valor) !== 1
                || strlen($valor) > strlen($maximo)
                || (strlen($valor) === strlen($maximo) && strcmp($valor, $maximo) > 0)) {
                $fallar('El valor debe ser un entero positivo canónico dentro del rango permitido.');
            }
        };
    }
}
