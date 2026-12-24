<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asigna a cada petición el identificador X-Request-ID que genera el gateway (o uno nuevo si falta
 * o no es válido). Al guardarlo en el Context de Laravel, aparece en todos los logs de la petición
 * y se reenvía a los servicios internos a los que se llame (ver AppServiceProvider).
 */
final class AsignarIdentificadorPeticion
{
    public const string CABECERA = 'X-Request-ID';

    public function handle(Request $request, Closure $next): Response
    {
        $recibido = $request->headers->get(self::CABECERA);
        $identificador = is_string($recibido) && preg_match('/\A[A-Za-z0-9._-]{8,128}\z/D', $recibido) === 1
            ? $recibido
            : bin2hex(random_bytes(16));

        Context::add('request_id', $identificador);

        $respuesta = $next($request);
        $respuesta->headers->set(self::CABECERA, $identificador);

        return $respuesta;
    }
}
