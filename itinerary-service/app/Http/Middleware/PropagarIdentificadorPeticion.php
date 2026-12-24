<?php

namespace App\Http\Middleware;

use Illuminate\Support\Facades\Context;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;

/**
 * Middleware del cliente HTTP: añade X-Request-ID a las llamadas dirigidas a los servicios propios,
 * para seguir una petición entre servicios. No se envía a terceros (proveedores LLM, Google, etc.).
 */
final class PropagarIdentificadorPeticion
{
    /** @param  list<string>  $clavesOrigen  Claves de configuración con el origen de cada servicio interno */
    public function __construct(private readonly array $clavesOrigen) {}

    public function __invoke(RequestInterface $peticion): RequestInterface
    {
        $identificador = Context::get('request_id');

        if (! is_string($identificador) || ! $this->esServicioInterno($peticion->getUri())) {
            return $peticion;
        }

        return $peticion->withHeader(AsignarIdentificadorPeticion::CABECERA, $identificador);
    }

    private function esServicioInterno(UriInterface $destino): bool
    {
        $buscado = $this->origen($destino->getScheme(), $destino->getHost(), $destino->getPort());

        foreach ($this->clavesOrigen as $clave) {
            $url = config($clave);
            $partes = is_string($url) ? parse_url($url) : false;

            if (is_array($partes) && isset($partes['scheme'], $partes['host'])
                && $this->origen($partes['scheme'], $partes['host'], $partes['port'] ?? null) === $buscado) {
                return true;
            }
        }

        return false;
    }

    private function origen(string $esquema, string $host, ?int $puerto): string
    {
        $esquema = strtolower($esquema);

        return $esquema.'://'.strtolower($host).':'.($puerto ?? ($esquema === 'https' ? 443 : 80));
    }
}
