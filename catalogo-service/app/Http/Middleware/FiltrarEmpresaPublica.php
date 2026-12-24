<?php

namespace App\Http\Middleware;

use App\Auth\EmpresaActual;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * El portal público de una empresa envía `organizacion_id` para ver solo su
 * catálogo; un recurso de otra empresa responde 404.
 */
final class FiltrarEmpresaPublica
{
    public function __construct(private readonly EmpresaActual $empresa) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->query->has('organizacion_id')) {
            return $next($request);
        }

        $organizacion = $request->query->all()['organizacion_id'];

        if (! EmpresaActual::esIdentificadorValido($organizacion)) {
            return response()->json([
                'message' => 'La empresa indicada no es válida.',
                'errors' => ['organizacion_id' => ['La empresa indicada no es válida.']],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->empresa->establecer($organizacion);

        return $next($request);
    }
}
