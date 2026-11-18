<?php

namespace App\Modules\Valoraciones\Services;

use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class AdaptadorValoracionCatalogo
{
    public function convertir(array $datos): VistaValoracionCatalogo
    {
        foreach (['id', 'usuario_id', 'valorable_id'] as $campo) {
            $this->id($datos[$campo] ?? null);
        }
        if (! in_array($datos['valorable_type'] ?? null, ['atractivo', 'establecimiento'], true)
            || ! is_int($datos['puntuacion'] ?? null) || $datos['puntuacion'] < 1 || $datos['puntuacion'] > 5
            || ! array_key_exists('comentario', $datos) || ($datos['comentario'] !== null && ! is_string($datos['comentario']))
            || ! is_bool($datos['visita_verificada'] ?? null)) {
            $this->invalida();
        }
        foreach (['created_at', 'updated_at'] as $campo) {
            if (! is_string($datos[$campo] ?? null)) {
                $this->invalida();
            }
            try {
                $datos[$campo] = Carbon::parse($datos[$campo]);
            } catch (Throwable) {
                $this->invalida();
            }
        }
        $datos['usuario_id'] = (int) $datos['usuario_id'];
        $datos['usuario'] = null;

        return new VistaValoracionCatalogo($datos);
    }

    public function resumen(array $datos): array
    {
        $this->id($datos['valorable_id'] ?? null);
        if (! in_array($datos['valorable_type'] ?? null, ['atractivo', 'establecimiento'], true)
            || ! is_int($datos['total_resenas'] ?? null) || $datos['total_resenas'] < 0
            || ! is_numeric($datos['promedio_puntuacion'] ?? null) || $datos['promedio_puntuacion'] < 0 || $datos['promedio_puntuacion'] > 5
            || ! is_array($datos['distribucion_estrellas'] ?? null)) {
            $this->invalida();
        }
        foreach ([5, 4, 3, 2, 1] as $estrella) {
            $fila = $datos['distribucion_estrellas'][$estrella] ?? null;
            if (! is_array($fila) || ($fila['estrella'] ?? null) !== $estrella || ! is_int($fila['cantidad'] ?? null) || $fila['cantidad'] < 0
                || ! is_numeric($fila['porcentaje'] ?? null) || $fila['porcentaje'] < 0 || $fila['porcentaje'] > 100) {
                $this->invalida();
            }
        }

        return $datos;
    }

    public function detalle(array $datos): array
    {
        $this->resumen($datos);
        if (! is_array($datos['valoraciones'] ?? null) || ! array_is_list($datos['valoraciones']) || count($datos['valoraciones']) !== $datos['total_resenas']) {
            $this->invalida();
        }
        $ids = [];
        foreach ($datos['valoraciones'] as $fila) {
            if (! is_array($fila)) {
                $this->invalida();
            }
            $valoracion = $this->convertir($fila);
            if ($valoracion->valorable_type !== $datos['valorable_type'] || (string) $valoracion->valorable_id !== (string) $datos['valorable_id'] || isset($ids[$valoracion->id])) {
                $this->invalida();
            }
            $ids[$valoracion->id] = true;
        }

        return $datos;
    }

    private function id(mixed $id): void
    {
        if ((! is_string($id) && ! is_int($id)) || preg_match('/\A[1-9][0-9]{0,18}\z/D', (string) $id) !== 1
            || (strlen((string) $id) === 19 && strcmp((string) $id, '9223372036854775807') > 0)) {
            $this->invalida();
        }
    }

    private function invalida(): never
    {
        throw new HttpException(502, 'Catálogo devolvió una valoración no válida.');
    }
}
