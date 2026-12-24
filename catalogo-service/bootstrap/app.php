<?php

use App\Http\Middleware\AsignarIdentificadorPeticion;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Http\Middleware\EstablecerEmpresaIdentidad;
use App\Http\Middleware\ExigirAdministradorActivo;
use App\Http\Middleware\ExigirOperadorActivo;
use App\Http\Middleware\FiltrarEmpresaPublica;
use App\Http\Middleware\RegistrarErroresServidor;
use App\Http\Middleware\ReiniciarEmpresaActual;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Primero de todos: así cualquier log de la petición lleva su identificador, y las respuestas 5xx quedan registradas.
        $middleware->prepend([AsignarIdentificadorPeticion::class, RegistrarErroresServidor::class, ReiniciarEmpresaActual::class]);
        $middleware->alias([
            'identidad.firmada' => AutenticarIdentidadFirmada::class,
            'operador.activo' => ExigirOperadorActivo::class,
            'administrador.activo' => ExigirAdministradorActivo::class,
            'empresa.identidad' => EstablecerEmpresaIdentidad::class,
            'empresa.publica' => FiltrarEmpresaPublica::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Un 404 de la API nunca revela el modelo ni el id consultado: un recurso de otra empresa responde
        // exactamente igual que uno inexistente.
        $exceptions->render(fn (NotFoundHttpException $error, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'Recurso no encontrado.'], 404)
            : null);
    })->create();
