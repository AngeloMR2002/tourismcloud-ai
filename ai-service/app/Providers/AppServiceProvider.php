<?php

namespace App\Providers;

use App\Http\Middleware\PropagarIdentificadorPeticion;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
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
        Http::globalRequestMiddleware(new PropagarIdentificadorPeticion(['services.contexto_turistico.catalogo_url']));
    }
}
