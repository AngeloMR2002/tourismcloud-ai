<?php

namespace App\Http\Middleware;

use App\Auth\IdentidadVerificada;
use Closure;
use Illuminate\Http\Request;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

final class ExigirOperadorActivo
{
    public function handle(#[SensitiveParameter] Request $request, Closure $next): Response
    {
        $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);

        if (! $identidad instanceof IdentidadVerificada) {
            return response()->json([
                'error' => [
                    'codigo' => 'identidad_no_autenticada',
                    'mensaje' => 'Se requiere una identidad firmada válida.',
                ],
            ], Response::HTTP_UNAUTHORIZED, ['WWW-Authenticate' => 'Bearer']);
        }

        if ($identidad->rol !== 'operador_turistico' || $identidad->estado !== 'activo') {
            return response()->json([
                'error' => [
                    'codigo' => 'operador_no_autorizado',
                    'mensaje' => 'Se requiere un operador turístico activo.',
                ],
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
