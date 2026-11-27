<?php

namespace App\Providers;

use App\Auth\IdentidadVerificada;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Http\Middleware\PropagarIdentificadorPeticion;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Context::add('servicio', 'ai-service');

        // Límite de generaciones por usuario, identificado por la afirmación firmada (no por IP:
        // todas las peticiones llegan desde el backend).
        RateLimiter::for('generacion-ia', function (Request $request): array {
            $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
            $usuario = $identidad instanceof IdentidadVerificada ? $identidad->identificador : 'anonimo';

            return [
                Limit::perMinute(max(1, (int) config('ia.generaciones_por_minuto')))->by('minuto:'.$usuario),
                Limit::perHour(max(1, (int) config('ia.generaciones_por_hora')))->by('hora:'.$usuario),
            ];
        });
        Http::globalRequestMiddleware(new PropagarIdentificadorPeticion(['services.contexto_turistico.catalogo_url']));
    }
}
