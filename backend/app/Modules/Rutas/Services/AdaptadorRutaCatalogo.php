<?php

namespace App\Modules\Rutas\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AdaptadorRutaCatalogo
{
    public function convertir(array $datos): VistaRutaCatalogo
    {
        if (! $this->idValido($datos['id'] ?? null) || ! $this->idValido($datos['destino_id'] ?? null)
            || ! is_string($datos['nombre'] ?? null) || ! in_array($datos['estado'] ?? null, ['activo', 'inactivo'], true)
            || ! is_numeric($datos['costo_entradas_referencial'] ?? null) || (float) $datos['costo_entradas_referencial'] < 0
            || ! is_int($datos['paradas_count'] ?? null) || $datos['paradas_count'] < 0
            || ! is_array($datos['destino'] ?? null) || ! $this->idValido($datos['destino']['id'] ?? null)
            || ! is_string($datos['destino']['nombre'] ?? null)
            || ! is_array($datos['paradas'] ?? null) || ! array_is_list($datos['paradas'])) {
            throw new HttpException(502, 'Catálogo devolvió una ruta no válida.');
        }
        $datos += ['descripcion' => null, 'distancia_km' => null, 'duracion_estimada_min' => null, 'imagen_portada' => null, 'portada_url' => null];
        if (($datos['descripcion'] !== null && ! is_string($datos['descripcion']))
            || ($datos['distancia_km'] !== null && (! is_numeric($datos['distancia_km']) || (float) $datos['distancia_km'] < 0 || (float) $datos['distancia_km'] > 99999999.99))
            || ($datos['duracion_estimada_min'] !== null && filter_var($datos['duracion_estimada_min'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 14400]]) === false)) {
            throw new HttpException(502, 'Catálogo devolvió datos no válidos.');
        }
        $datos['duracion_estimada_min'] = $datos['duracion_estimada_min'] === null ? null : (int) $datos['duracion_estimada_min'];
        $datos['destino'] = (object) $datos['destino'];
        $datos['paradas'] = collect($datos['paradas'])->map(function ($parada): object {
            if (! is_array($parada) || ! $this->idValido($parada['id'] ?? null) || ! $this->idValido($parada['atractivo_id'] ?? null)
                || ! is_int($parada['orden'] ?? null) || $parada['orden'] < 1 || ! array_key_exists('atractivo', $parada)) {
                throw new HttpException(502, 'Catálogo devolvió una parada no válida.');
            }
            if ($parada['atractivo'] !== null) {
                $atractivo = $parada['atractivo'];
                if (! is_array($atractivo) || ! $this->idValido($atractivo['id'] ?? null) || ! is_string($atractivo['nombre'] ?? null)
                    || ! is_numeric($atractivo['costo_entrada'] ?? null)
                    || (($atractivo['descripcion'] ?? null) !== null && ! is_string($atractivo['descripcion']))) {
                    throw new HttpException(502, 'Catálogo devolvió un atractivo no válido.');
                }
                $this->coordenadas($atractivo);
                $parada['atractivo'] = new VistaRutaCatalogo($atractivo);
            }

            return (object) $parada;
        })->sortBy('orden')->values();
        if ($datos['paradas']->count() !== $datos['paradas_count']) {
            throw new HttpException(502, 'Catálogo devolvió un conteo de paradas no válido.');
        }
        $datos['portada_url'] = $this->url($datos['portada_url']);

        return new VistaRutaCatalogo($datos);
    }

    public function opciones(array $datos, bool $privadas = false): array
    {
        if (! is_array($datos['destinos'] ?? null) || ! array_is_list($datos['destinos'])) {
            throw new HttpException(502, 'Catálogo devolvió opciones no válidas.');
        }
        $permitidos = [];
        foreach ($datos['destinos'] as $destino) {
            if (! is_array($destino) || ! $this->idValido($destino['id'] ?? null) || ! is_string($destino['nombre'] ?? null)
                || ! in_array($destino['estado'] ?? null, ['activo', 'inactivo'], true)) {
                throw new HttpException(502, 'Catálogo devolvió opciones no válidas.');
            }
            $permitidos[(string) $destino['id']] = true;
        }
        if ($privadas) {
            if (! is_array($datos['atractivos_por_destino'] ?? null)) {
                throw new HttpException(502, 'Catálogo devolvió atractivos no válidos.');
            }
            foreach ($datos['atractivos_por_destino'] as $destino => $atractivos) {
                if (! isset($permitidos[(string) $destino]) || ! is_array($atractivos) || ! array_is_list($atractivos)) {
                    throw new HttpException(502, 'Catálogo devolvió atractivos no válidos.');
                }
                foreach ($atractivos as $atractivo) {
                    if (! is_array($atractivo) || ! $this->idValido($atractivo['id'] ?? null) || ! is_string($atractivo['nombre'] ?? null) || ! is_numeric($atractivo['costo'] ?? null)) {
                        throw new HttpException(502, 'Catálogo devolvió un atractivo no válido.');
                    }
                    $this->coordenadas($atractivo);
                }
            }
        }

        return $datos;
    }

    private function coordenadas(array $datos): void
    {
        foreach (['latitud' => 90, 'longitud' => 180] as $campo => $limite) {
            if (($datos[$campo] ?? null) !== null && (! is_numeric($datos[$campo]) || abs((float) $datos[$campo]) > $limite)) {
                throw new HttpException(502, 'Catálogo devolvió coordenadas no válidas.');
            }
        }
    }

    public function paginar(array $respuesta, string $ruta, array $filtros = [], bool $operador = false): LengthAwarePaginator
    {
        $meta = $operador ? ($respuesta['meta'] ?? []) : $respuesta;
        if (! is_array($respuesta['data'] ?? null) || ! array_is_list($respuesta['data']) || ! is_array($meta)
            || ! is_int($meta['total'] ?? null) || $meta['total'] < 0
            || ! is_int($meta['per_page'] ?? null) || $meta['per_page'] < 1
            || ! is_int($meta['current_page'] ?? null) || $meta['current_page'] < 1) {
            throw new HttpException(502, 'Catálogo devolvió una paginación no válida.');
        }

        return new LengthAwarePaginator(collect($respuesta['data'])->map(function ($datos): VistaRutaCatalogo {
            if (! is_array($datos)) {
                throw new HttpException(502, 'Catálogo devolvió un ruta no válido.');
            }

            return $this->convertir($datos);
        }), $meta['total'], $meta['per_page'], $meta['current_page'], ['path' => $ruta, 'query' => array_diff_key($filtros, ['page' => true])]);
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
