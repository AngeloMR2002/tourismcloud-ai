<?php

use Illuminate\Support\Facades\Route;

Route::get('/storage/establecimientos/{carpeta}/{archivo}', \App\Modules\Establecimientos\Controllers\ImagenPublicaEstablecimientoController::class)
    ->withoutMiddleware('web')
    ->whereIn('carpeta', ['portadas', 'galeria'])
    ->where('archivo', '[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp|avif|jfif)');

Route::get('/storage/atractivos/{carpeta}/{archivo}', \App\Modules\Atractivos\Controllers\ImagenPublicaAtractivoController::class)
    ->withoutMiddleware('web')
    ->whereIn('carpeta', ['portadas', 'galeria'])
    ->where('archivo', '[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp|avif|jfif)');

// Microservicio sin pantallas: la raíz solo identifica el servicio (el gateway nunca envía aquí al navegador).
Route::get('/', fn () => response()->json(['servicio' => 'catalogo-service', 'version' => config('app.version')]));
Route::get('/storage/rutas/portadas/{archivo}', \App\Modules\Rutas\Controllers\ImagenPublicaRutaController::class)
    ->withoutMiddleware('web')
    ->where('archivo', '[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp)');
