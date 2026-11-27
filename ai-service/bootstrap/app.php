<?php

use App\Http\Middleware\AsignarIdentificadorPeticion;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Http\Middleware\RegistrarErroresServidor;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: [
            __DIR__.'/../app/Modules/GeneracionItinerarios/routes.php',
            __DIR__.'/../app/Modules/Recomendaciones/routes.php',
        ],
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Primero de todos: así cualquier log de la petición lleva su identificador, y las respuestas 5xx quedan registradas.
        $middleware->prepend([AsignarIdentificadorPeticion::class, RegistrarErroresServidor::class]);
        $middleware->alias(['identidad.firmada' => AutenticarIdentidadFirmada::class]);
        // Laravel adelanta ThrottleRequests según su lista de prioridades. La identidad debe verificarse
        // antes, porque el límite de generaciones se aplica por usuario.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: AutenticarIdentidadFirmada::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request): bool => $request->is('api/*') || $request->expectsJson());
    })->create();
