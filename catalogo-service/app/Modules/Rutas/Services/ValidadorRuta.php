<?php

namespace App\Modules\Rutas\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ValidadorRuta
{
    public function guardar(array $datos, bool $creacion): array
    {
        if (array_key_exists('paradas', $datos) && (! is_array($datos['paradas']) || ! array_is_list($datos['paradas']))) {
            throw ValidationException::withMessages(['paradas' => 'Las paradas deben ser una lista ordenada.']);
        }
        $reglas = $this->reglas($creacion);
        $this->soloCampos($datos, array_filter(array_keys($reglas), fn (string $campo): bool => ! str_contains($campo, '.')));
        if (isset($datos['quitar_portada']) && ! is_bool($datos['quitar_portada'])) {
            throw ValidationException::withMessages(['quitar_portada' => 'Indica un booleano JSON.']);
        }

        return Validator::make($datos, $reglas)->validate();
    }

    /**
     * Reglas del cuerpo al crear o actualizar una ruta. Públicas para generar con ellas el contrato
     * OpenAPI: la documentación no repite las reglas, las lee de aquí.
     *
     * @return array<string, list<string>>
     */
    public function reglas(bool $creacion): array
    {
        $presencia = $creacion ? ['required'] : ['sometimes', 'required'];
        $reglas = [
            'destino_id' => [...$presencia, 'integer', 'min:1', 'max:9223372036854775807'],
            'nombre' => [...$presencia, 'string', 'max:150'],
            'estado' => [...$presencia, 'in:activo,inactivo'],
            'descripcion' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'distancia_km' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'duracion_estimada_min' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:14400'],
            'paradas' => [...$presencia, 'array', 'list', 'min:2'],
            'paradas.*' => ['bail', 'required', 'integer', 'min:1', 'max:9223372036854775807', 'distinct'],
            'portada_carga' => ['sometimes', 'required', 'uuid'],
        ];
        if (! $creacion) {
            $reglas['quitar_portada'] = ['sometimes', 'boolean'];
        }

        return $reglas;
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

    private function soloCampos(array $datos, array $permitidos): void
    {
        if (array_diff(array_keys($datos), $permitidos) !== []) {
            throw ValidationException::withMessages(['datos' => 'La petición contiene campos no permitidos.']);
        }
    }
}
