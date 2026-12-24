<?php

use Illuminate\Support\Facades\Route;

// Microservicio sin pantallas: la raíz solo identifica el servicio (el gateway nunca envía aquí al navegador).
Route::get('/', fn () => response()->json(['servicio' => 'itinerary-service', 'version' => config('app.version')]));
