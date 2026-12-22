<?php

namespace App\Providers;

use App\Http\Middleware\FiltrarCatalogoPorPortal;
use App\Http\Middleware\PropagarIdentificadorPeticion;
use App\Modules\Itinerarios\Services\ItinerariosRemotos;
use App\Modules\Usuarios\Models\Favorito;
use App\Services\PortalActual;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(PortalActual::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Context::add('servicio', 'backend');
        Http::globalRequestMiddleware(new PropagarIdentificadorPeticion([
            'catalogo.url', 'itinerary.url', 'services.ai.url',
        ]));
        Http::globalRequestMiddleware(new FiltrarCatalogoPorPortal);

        View::composer('components.favorite-button', function ($view): void {
            $request = request();
            $key = 'catalog_favorite_keys';
            if (! $request->attributes->has($key)) {
                $keys = $request->user()
                    ? Favorito::where('usuario_id', $request->user()->id)
                        ->get(['tipo', 'recurso_id'])->mapWithKeys(fn ($item) => [$item->tipo.':'.$item->recurso_id => true])->all()
                    : [];
                $request->attributes->set($key, $keys);
            }
            $view->with('favoriteKeys', $request->attributes->get($key));
        });

        // Itinerarios editables del turista para el botón "Agregar a mi itinerario" de los catálogos.
        View::composer('components.agregar-itinerario', function ($view): void {
            $usuario = request()->user();
            $destino = $view->getData()['item']->destino_id ?? null;
            // Una cuenta desactivada con la sesión abierta no puede consultar itinerary-service (403): sin esta
            // condición, el botón tumbaría toda la página del catálogo en lugar de ocultarse.
            $view->with('itinerariosUsuario', $usuario?->isTurista() && $usuario->estado === 'activo' && $destino !== null
                ? app(ItinerariosRemotos::class)->opciones((string) $destino)
                : collect());
        });

        // Permite a Laravel buscar plantillas en los directorios Resources/views de cada módulo
        // para que llamadas como view('usuarios.auth.login') o view('destinos.index') funcionen directamente.
        if (is_dir(app_path('Modules'))) {
            foreach (glob(app_path('Modules/*/Resources/views')) as $moduleViews) {
                View::addLocation($moduleViews);
            }
        }
    }
}
