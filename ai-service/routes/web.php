<?php

use Illuminate\Support\Facades\Route;

// Microservicio sin pantallas: la raíz solo identifica el servicio (el gateway nunca envía aquí al navegador).
Route::get('/', fn () => response()->json(['servicio' => 'ai-service', 'version' => config('app.version')]));
