<?php

namespace App\Modules\Destinos\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AdaptadorDestinoCatalogo
{
    public function convertir(array $datos): stdClass
    {
        if (! isset($datos['id'], $datos['nombre'], $datos['pais'], $datos['estado'])
            || ! $this->identificadorValido($datos['id'])
            || ! is_string($datos['nombre']) || ! is_string($datos['pais'])
            || ! in_array($datos['estado'], ['activo', 'inactivo'], true)) {
            throw new HttpException(502, 'Catálogo devolvió un destino no válido.');
        }
        foreach (['descripcion', 'region', 'ciudad'] as $campo) {
            if (isset($datos[$campo]) && ! is_string($datos[$campo])) {
                throw new HttpException(502, 'Catálogo devolvió un destino no válido.');
            }
        }
        if (isset($datos['operador_id']) && ! $this->identificadorValido($datos['operador_id'])) {
            throw new HttpException(502, 'Catálogo devolvió un operador no válido.');
        }
        foreach (['latitud' => 90, 'longitud' => 180] as $campo => $limite) {
            if (isset($datos[$campo]) && (! is_numeric($datos[$campo]) || abs((float) $datos[$campo]) > $limite)) {
                throw new HttpException(502, 'Catálogo devolvió coordenadas no válidas.');
            }
        }

        return (object) array_replace([
            'descripcion' => null, 'region' => null, 'ciudad' => null,
            'latitud' => null, 'longitud' => null, 'operador_id' => null, 'operador' => null, 'imagen_portada' => null,
        ], $datos, ['operador' => null, 'portada_url' => $this->urlPortada($datos['portada_url'] ?? null)]);
    }

    /** Acepta HTTPS, o el mismo origen público del catálogo en local; las rutas relativas usan ese origen. */
    private function urlPortada(mixed $url): ?string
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
            || isset($partes['user']) || isset($partes['pass']) || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1
            || (($partes['scheme'] ?? '') !== 'https' && ! (($partes['scheme'] ?? '') === ($base['scheme'] ?? '')
                && ($partes['host'] ?? '') === ($base['host'] ?? '') && ($partes['port'] ?? null) === ($base['port'] ?? null)))) {
            throw new HttpException(502, 'Catálogo devolvió una URL no válida.');
        }

        return $url;
    }

    private function identificadorValido(mixed $id): bool
    {
        return (is_int($id) || is_string($id))
            && preg_match('/\A[1-9][0-9]{0,18}\z/D', (string) $id) === 1
            && (strlen((string) $id) < 19 || strcmp((string) $id, '9223372036854775807') <= 0);
    }

    public function paginar(array $respuesta, string $ruta): LengthAwarePaginator
    {
        $datos = $respuesta['data'] ?? null;
        $meta = $respuesta['meta'] ?? null;
        if (! is_array($datos) || ! array_is_list($datos) || ! is_array($meta)
            || ! is_int($meta['total'] ?? null) || $meta['total'] < 0
            || ! is_int($meta['per_page'] ?? null) || $meta['per_page'] < 1
            || ! is_int($meta['current_page'] ?? null) || $meta['current_page'] < 1) {
            throw new HttpException(502, 'Catálogo devolvió una paginación no válida.');
        }
        $destinos = collect($datos)->map(function (mixed $datos): stdClass {
            if (! is_array($datos)) {
                throw new HttpException(502, 'Catálogo devolvió un destino no válido.');
            }

            return $this->convertir($datos);
        });

        return new LengthAwarePaginator($destinos, $meta['total'], $meta['per_page'], $meta['current_page'], ['path' => $ruta]);
    }
}
