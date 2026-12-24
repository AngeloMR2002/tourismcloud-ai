<?php

namespace App\Http\Middleware;

use App\Auth\IdentidadVerificada;
use Closure;
use Illuminate\Http\Request;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Segunda capa tras el firmador del backend: la gestión de destinos y la moderación son solo de un
 * administrador activo, de empresa o de la plataforma.
 */
final class ExigirAdministradorActivo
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

        if (! in_array($identidad->rol, ['administrador', 'administrador_plataforma'], true) || $identidad->estado !== 'activo') {
            return response()->json([
                'error' => [
                    'codigo' => 'administrador_no_autorizado',
                    'mensaje' => 'Se requiere un administrador activo.',
                ],
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
