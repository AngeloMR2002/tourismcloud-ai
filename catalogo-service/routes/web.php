<?php

use App\Modules\Atractivos\Controllers\ImagenPublicaAtractivoController;
use App\Modules\Destinos\Controllers\ImagenPublicaDestinoController;
use App\Modules\Establecimientos\Controllers\ImagenPublicaEstablecimientoController;
use App\Modules\Rutas\Controllers\ImagenPublicaRutaController;
use Illuminate\Support\Facades\Route;

Route::get('/storage/establecimientos/{carpeta}/{archivo}', ImagenPublicaEstablecimientoController::class)
    ->withoutMiddleware('web')
    ->whereIn('carpeta', ['portadas', 'galeria'])
    ->where('archivo', '[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp|avif|jfif)');

Route::get('/storage/atractivos/{carpeta}/{archivo}', ImagenPublicaAtractivoController::class)
    ->withoutMiddleware('web')
    ->whereIn('carpeta', ['portadas', 'galeria'])
    ->where('archivo', '[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp|avif|jfif)');

// Microservicio sin pantallas: la raíz solo identifica el servicio (el gateway nunca envía aquí al navegador).
Route::get('/', fn () => response()->json(['servicio' => 'catalogo-service', 'version' => config('app.version')]));
Route::get('/storage/destinos/portadas/{archivo}', ImagenPublicaDestinoController::class)
    ->withoutMiddleware('web')
    ->where('archivo', '[A-Za-z0-9_-]+\.(?:jpg|png|webp)');
Route::get('/storage/rutas/portadas/{archivo}', ImagenPublicaRutaController::class)
    ->withoutMiddleware('web')
    ->where('archivo', '[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp)');
