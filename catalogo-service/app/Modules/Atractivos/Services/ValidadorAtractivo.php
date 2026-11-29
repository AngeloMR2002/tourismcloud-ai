<?php

namespace App\Modules\Atractivos\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use stdClass;

class ValidadorAtractivo
{
    public const array DIAS = ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'];

    public function guardar(array $datos, bool $creacion): array
    {
        $datos = $this->normalizar($datos);
        $reglas = $this->reglas($creacion);
        $this->soloCampos($datos, array_filter(array_keys($reglas), fn ($campo) => ! str_contains($campo, '.')));
        $validador = Validator::make($datos, $reglas);
        $validador->after(function ($validador) use ($datos): void {
            foreach (is_array($datos['horarios'] ?? null) ? $datos['horarios'] : [] as $dia => $horas) {
                if (! is_array($horas)) {
                    continue;
                }
                $abre = $horas['abre'] ?? null;
                $cierra = $horas['cierra'] ?? null;
                if (($abre || $cierra) && (! $abre || ! $cierra || (is_string($abre) && is_string($cierra) && $cierra <= $abre))) {
                    $validador->errors()->add('horarios.'.$dia, 'Indica apertura y cierre; el cierre debe ser posterior a la apertura.');
                }
            }
        });

        return $validador->validate();
    }

    /**
     * Reglas del cuerpo al crear o actualizar un atractivo. Públicas para generar con ellas el contrato
     * OpenAPI: la documentación no repite las reglas, las lee de aquí.
     *
     * @return array<string, list<string>>
     */
    public function reglas(bool $creacion): array
    {
        $presencia = $creacion ? ['required'] : ['sometimes', 'required'];

        return [
            'destino_id' => [...$presencia, 'integer', 'min:1', 'max:9223372036854775807'],
            'nombre' => [...$presencia, 'string', 'max:150'],
            'descripcion' => [...$presencia, 'string', 'max:5000'],
            'costo_entrada' => [...$presencia, 'numeric', 'min:0', 'max:99999999.99'],
            'duracion_estimada_min' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10080'],
            'latitud' => [...$presencia, 'numeric', 'between:-90,90'],
            'longitud' => [...$presencia, 'numeric', 'between:-180,180'],
            'estado' => [...$presencia, 'in:activo,inactivo'],
            'categorias' => [...$presencia, 'array', 'min:1'],
            'categorias.*' => ['bail', 'integer', 'min:1', 'distinct', 'exists:categorias_interes,id'],
            'portada_carga' => [$creacion ? 'required' : 'sometimes', 'uuid'],
            'galeria_cargas' => ['sometimes', 'array', 'max:5'],
            'galeria_cargas.*' => ['required', 'uuid', 'distinct'],
            'eliminar_imagenes' => ['sometimes', 'array'],
            'eliminar_imagenes.*' => ['integer', 'min:1', 'distinct'],
            'horarios' => ['sometimes', 'array:'.implode(',', self::DIAS)],
            'horarios.*' => ['nullable', 'array:abre,cierra'],
            'horarios.*.abre' => ['nullable', 'date_format:H:i'],
            'horarios.*.cierra' => ['nullable', 'date_format:H:i'],
        ];
    }

    public function estado(array $datos): array
    {
        $this->soloCampos($datos, ['estado']);

        return Validator::make($datos, $this->reglasEstado())->validate();
    }

    /** @return array<string, list<string>> */
    public function reglasEstado(): array
    {
        return ['estado' => ['required', 'in:activo,inactivo']];
    }

    public function galeria(array $datos): array
    {
        $this->soloCampos($datos, ['cargas']);

        return Validator::make($datos, $this->reglasGaleria())->validate()['cargas'];
    }

    /** @return array<string, list<string>> */
    public function reglasGaleria(): array
    {
        return ['cargas' => ['required', 'array', 'min:1', 'max:5'], 'cargas.*' => ['required', 'uuid', 'distinct']];
    }

    private function soloCampos(array $datos, array $permitidos): void
    {
        if (array_diff(array_keys($datos), $permitidos) !== []) {
            throw ValidationException::withMessages(['datos' => 'La petición contiene campos no permitidos.']);
        }
    }

    private function normalizar(mixed $datos): mixed
    {
        if ($datos instanceof stdClass) {
            $datos = get_object_vars($datos);
        }

        return is_array($datos) ? array_map($this->normalizar(...), $datos) : $datos;
    }
}
