<?php

namespace App\Http\Middleware;

use App\Auth\EmpresaActual;
use App\Auth\IdentidadVerificada;
use Closure;
use Illuminate\Http\Request;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Delimita la petición firmada a la empresa de la identidad. Administradores de
 * empresa, operadores y proveedores trabajan siempre dentro de su empresa; el
 * administrador de la plataforma y los turistas no tienen empresa ni alcance.
 */
final class EstablecerEmpresaIdentidad
{
    public function __construct(private readonly EmpresaActual $empresa) {}

    public function handle(#[SensitiveParameter] Request $request, Closure $next): Response
    {
        $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);

        if (! $identidad instanceof IdentidadVerificada || in_array($identidad->rol, ['turista', 'administrador_plataforma'], true)) {
            return $next($request);
        }

        if ($identidad->organizacion === null) {
            return response()->json([
                'error' => [
                    'codigo' => 'empresa_requerida',
                    'mensaje' => 'La cuenta debe pertenecer a una empresa.',
                ],
            ], Response::HTTP_FORBIDDEN);
        }

        $this->empresa->establecer($identidad->organizacion);

        return $next($request);
    }
}
