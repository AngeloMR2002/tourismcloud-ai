<?php

namespace App\Http\Middleware;

use App\Services\PortalActual;
use GuzzleHttp\Psr7\Query;
use Psr\Http\Message\RequestInterface;

/**
 * Middleware del cliente HTTP: en las páginas de un portal (/e/{slug}), las consultas al catálogo público
 * (/api/catalogo/*) llevan la empresa de ese portal, así cada portal solo muestra lo suyo y un recurso de
 * otra empresa responde 404. Esas consultas no van firmadas: añadir el parámetro no invalida ninguna identidad.
 * Fuera de un portal no se filtra aquí (un itinerario puede ser de otra empresa); lo decide CatalogoRemoto.
 */
final class FiltrarCatalogoPorPortal
{
    public function __invoke(RequestInterface $peticion): RequestInterface
    {
        $portal = app(PortalActual::class);
        $empresa = $portal->desdeUrl() ? $portal->organizacionId() : null;
        $catalogo = parse_url((string) config('catalogo.url'));
        $destino = $peticion->getUri();

        if ($empresa === null || $peticion->getMethod() !== 'GET' || ! is_array($catalogo)
            || strtolower($destino->getHost()) !== strtolower($catalogo['host'] ?? '')
            || ($destino->getPort() ?? null) !== ($catalogo['port'] ?? null)
            || ! str_starts_with($destino->getPath(), '/api/catalogo/')) {
            return $peticion;
        }

        $parametros = Query::parse($destino->getQuery());

        if (array_key_exists('organizacion_id', $parametros)) {
            return $peticion;
        }

        $consulta = ltrim($destino->getQuery().'&organizacion_id='.$empresa, '&');

        return $peticion->withUri($destino->withQuery($consulta));
    }
}
