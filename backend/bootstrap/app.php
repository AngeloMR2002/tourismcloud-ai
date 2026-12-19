<?php

use App\Http\Middleware\AsignarIdentificadorPeticion;
use App\Http\Middleware\RegistrarErroresServidor;
use App\Http\Middleware\ResolverPortal;
use App\Http\Middleware\SetInterfaceLocale;
use App\Modules\Usuarios\Http\Middleware\RoleMiddleware;
use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Railway terminates HTTPS at its proxy. Trust forwarded headers so
        // Laravel generates HTTPS URLs for Vite assets and redirects.
        $middleware->trustProxies(at: '*');

        // Primero de todos: así cualquier log de la petición lleva su identificador, y las respuestas 5xx quedan registradas.
        $middleware->prepend([AsignarIdentificadorPeticion::class, RegistrarErroresServidor::class]);

        // El portal va antes del idioma: sin elección del visitante, se usa el idioma de la empresa.
        $middleware->web(append: [ResolverPortal::class, SetInterfaceLocale::class]);

        // Mercado Pago no envía token CSRF: el aviso se autentica con su firma (WebhookMercadoPagoController).
        $middleware->validateCsrfTokens(except: ['webhooks/mercadopago']);

        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);

        // El rol se comprueba antes de cargar los modelos de la ruta: quien no tiene el rol recibe 403 tanto si el
        // recurso existe como si no, y no puede descubrir qué identificadores existen (p. ej. de otras empresas).
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: RoleMiddleware::class);

        // Si un usuario ya logueado entra a /login, va a su panel
        $middleware->redirectUsersTo(function (Request $request) {
            /** @var Usuario|null $user */
            $user = $request->user();

            return $user ? $user->homeUrl() : '/';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Un 404 nunca revela el modelo ni el identificador buscado: el de otra empresa y el inexistente son idénticos.
        $exceptions->render(fn (NotFoundHttpException $e, Request $request) => $request->is('api/*') || $request->expectsJson()
            ? response()->json(['message' => __('Resource not found.')], 404)
            : null);
    })->create();
