<?php

namespace App\Http\Middleware;

use App\Services\PortalActual;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetInterfaceLocale
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Primero lo que eligió el visitante; si no eligió, el idioma de la empresa del portal.
        $locale = $request->session()->get('interface_locale')
            ?? $request->cookie('tc_locale')
            ?? app(PortalActual::class)->empresa()?->idioma
            ?? 'es';
        App::setLocale(in_array($locale, ['es', 'en'], true) ? $locale : 'es');

        return $next($request);
    }
}
