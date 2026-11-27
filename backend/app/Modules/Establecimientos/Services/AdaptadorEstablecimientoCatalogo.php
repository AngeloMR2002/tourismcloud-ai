<?php

namespace App\Modules\Establecimientos\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AdaptadorEstablecimientoCatalogo
{
    public function convertir(array $datos): VistaEstablecimientoCatalogo
    {
        if (! $this->idValido($datos['id'] ?? null) || ! $this->idValido($datos['destino_id'] ?? null)
            || ! is_string($datos['nombre'] ?? null) || ! in_array($datos['tipo'] ?? null, ['hotel', 'restaurante', 'transporte', 'agencia', 'otro'], true)
            || ! is_string($datos['direccion'] ?? null) || ! in_array($datos['rango_precio'] ?? null, ['Bajo', 'Medio', 'Alto', 'Lujoso'], true)
            || ! in_array($datos['estado'] ?? null, ['activo', 'inactivo'], true)) {
            throw new HttpException(502, 'Catálogo devolvió un establecimiento no válido.');
        }
        $datos = array_replace([
            'descripcion' => null, 'latitud' => null, 'longitud' => null,
            'imagen_portada' => null, 'portada_url' => null, 'destino' => null,
            'categorias' => [], 'imagenes' => [], 'horarios' => [],
        ], $datos);
        if ($datos['descripcion'] !== null && ! is_string($datos['descripcion'])) {
            throw new HttpException(502, 'Catálogo devolvió datos no válidos.');
        }
        foreach (['latitud' => 90, 'longitud' => 180] as $campo => $limite) {
            if ($datos[$campo] !== null && (! is_numeric($datos[$campo]) || abs((float) $datos[$campo]) > $limite)) {
                throw new HttpException(502, 'Catálogo devolvió coordenadas no válidas.');
            }
        }
        foreach (['categorias', 'imagenes', 'horarios'] as $campo) {
            if (! is_array($datos[$campo])) {
                throw new HttpException(502, 'Catálogo devolvió relaciones no válidas.');
            }
        }
        foreach ($datos['horarios'] as $dia => $horario) {
            if (! in_array($dia, ['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'], true)
                || ($horario !== null && (! is_array($horario) || ! is_string($horario['abre'] ?? null) || ! is_string($horario['cierra'] ?? null)))) {
                throw new HttpException(502, 'Catálogo devolvió horarios no válidos.');
            }
        }
        if ($datos['destino'] !== null && (! is_array($datos['destino']) || ! is_string($datos['destino']['nombre'] ?? null))) {
            throw new HttpException(502, 'Catálogo devolvió un destino no válido.');
        }
        $datos['destino'] = $datos['destino'] === null ? null : (object) $datos['destino'];
        $datos['categorias'] = collect($datos['categorias'])->map(function ($categoria): object {
            if (! is_array($categoria) || ! $this->idValido($categoria['id'] ?? null) || ! is_string($categoria['nombre'] ?? null)) {
                throw new HttpException(502, 'Catálogo devolvió una categoría no válida.');
            }

            return (object) $categoria;
        });
        $datos['imagenes'] = collect($datos['imagenes'])->map(function ($imagen): object {
            if (! is_array($imagen) || ! $this->idValido($imagen['id'] ?? null)) {
                throw new HttpException(502, 'Catálogo devolvió una imagen no válida.');
            }
            $imagen['url'] = $this->url($imagen['url'] ?? null);

            return (object) $imagen;
        });
        $datos['portada_url'] = $this->url($datos['portada_url']);

        return new VistaEstablecimientoCatalogo($datos + [
            'imagenes_count' => $datos['imagenes']->count(), 'valoraciones' => collect(),
            'total_resenas' => 0, 'promedio_puntuacion' => 0.0, 'mi_valoracion' => null, 'distribucion_estrellas' => [],
        ]);
    }

    public function paginar(array $respuesta, string $ruta, array $filtros = [], bool $proveedor = false): LengthAwarePaginator
    {
        $meta = $proveedor ? ($respuesta['meta'] ?? []) : $respuesta;
        if (! is_array($respuesta['data'] ?? null) || ! array_is_list($respuesta['data']) || ! is_array($meta)
            || ! is_int($meta['total'] ?? null) || $meta['total'] < 0
            || ! is_int($meta['per_page'] ?? null) || $meta['per_page'] < 1
            || ! is_int($meta['current_page'] ?? null) || $meta['current_page'] < 1) {
            throw new HttpException(502, 'Catálogo devolvió una paginación no válida.');
        }

        return new LengthAwarePaginator(collect($respuesta['data'])->map(function ($datos): VistaEstablecimientoCatalogo {
            if (! is_array($datos)) {
                throw new HttpException(502, 'Catálogo devolvió un establecimiento no válido.');
            }

            return $this->convertir($datos);
        }), $meta['total'], $meta['per_page'], $meta['current_page'], ['path' => $ruta, 'query' => array_diff_key($filtros, ['page' => true])]);
    }

    public function opciones(array $datos): array
    {
        foreach (['destinos', 'categorias'] as $campo) {
            if (! is_array($datos[$campo] ?? null) || ! array_is_list($datos[$campo])) {
                throw new HttpException(502, 'Catálogo devolvió opciones no válidas.');
            }
            foreach ($datos[$campo] as $opcion) {
                if (! is_array($opcion) || ! $this->idValido($opcion['id'] ?? null) || ! is_string($opcion['nombre'] ?? null)) {
                    throw new HttpException(502, 'Catálogo devolvió opciones no válidas.');
                }
            }
        }

        return $datos;
    }

    private function idValido(mixed $id): bool
    {
        return (is_string($id) || is_int($id)) && preg_match('/\A[1-9][0-9]{0,18}\z/D', (string) $id) === 1
            && (strlen((string) $id) < 19 || strcmp((string) $id, '9223372036854775807') <= 0);
    }

    private function url(mixed $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }
        if (! is_string($url)) {
            throw new HttpException(502, 'Catálogo devolvió una URL no válida.');
        }
        $origen = rtrim((string) config('catalogo.url_publica'), '/');
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $url = $origen.$url;
        }
        $partes = parse_url($url);
        $base = parse_url($origen);
        if (filter_var($url, FILTER_VALIDATE_URL) === false || ! is_array($partes) || ! is_array($base)
            || isset($partes['user']) || isset($partes['pass']) || preg_match('/[\x00-\x20\x7f\\\\]/', $url)
            || (($partes['scheme'] ?? '') !== 'https' && ! (($partes['scheme'] ?? '') === ($base['scheme'] ?? '')
                && ($partes['host'] ?? '') === ($base['host'] ?? '') && ($partes['port'] ?? null) === ($base['port'] ?? null)))) {
            throw new HttpException(502, 'Catálogo devolvió una URL no válida.');
        }

        return $url;
    }
}
