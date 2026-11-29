<?php

use App\Modules\Actividades\Providers\ActividadServiceProvider;
use App\Modules\Agenda\Providers\AgendaServiceProvider;
use App\Modules\Atractivos\Providers\AtractivoServiceProvider;
use App\Modules\Dashboard\Providers\DashboardServiceProvider;
use App\Modules\Destinos\Providers\DestinoServiceProvider;
use App\Modules\Establecimientos\Providers\EstablecimientoServiceProvider;
use App\Modules\Itinerarios\Providers\ItinerarioServiceProvider;
use App\Modules\Preferencias\Providers\PreferenciaServiceProvider;
use App\Modules\Recomendaciones\Providers\RecomendacionServiceProvider;
use App\Modules\Rutas\Providers\RutaServiceProvider;
use App\Modules\Usuarios\Providers\UsuarioServiceProvider;
use App\Modules\Valoraciones\Providers\ValoracionServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\DocumentacionApiServiceProvider;

return [
    AppServiceProvider::class,
    DocumentacionApiServiceProvider::class,
    UsuarioServiceProvider::class,
    DestinoServiceProvider::class,
    AtractivoServiceProvider::class,
    EstablecimientoServiceProvider::class,
    PreferenciaServiceProvider::class,
    ActividadServiceProvider::class,
    RutaServiceProvider::class,
    DashboardServiceProvider::class,
    ItinerarioServiceProvider::class,
    AgendaServiceProvider::class,
    ValoracionServiceProvider::class,
    RecomendacionServiceProvider::class,
];
