<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registra en el log toda respuesta 5xx, incluidas las de abort(503), que Laravel no registra por sí
 * mismo. Junto con el request_id permite ver en qué servicio falló una petición y cuánto tardó.
 * No incluye la query string, que podría contener datos personales.
 */
final class RegistrarErroresServidor
{
    public function handle(Request $request, Closure $next): Response
    {
        $inicio = hrtime(true);
        $respuesta = $next($request);

        if ($respuesta->getStatusCode() >= 500) {
            Log::warning('Respuesta con error del servidor.', [
                'metodo' => $request->getMethod(),
                'ruta' => '/'.ltrim($request->path(), '/'),
                'estado' => $respuesta->getStatusCode(),
                'duracion_ms' => (int) round((hrtime(true) - $inicio) / 1_000_000),
            ]);
        }

        return $respuesta;
    }
}
