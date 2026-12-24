<?php

namespace App\Http\Middleware;

use App\Auth\EmpresaActual;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cada petición empieza sin empresa: el alcance de una petición anterior no debe
 * sobrevivir en procesos de larga duración (workers, Octane, tests).
 */
final class ReiniciarEmpresaActual
{
    public function __construct(private readonly EmpresaActual $empresa) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->empresa->establecer(null);

        return $next($request);
    }
}
