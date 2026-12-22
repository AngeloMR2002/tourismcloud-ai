<?php

use App\Modules\GeneracionItinerarios\Http\Controllers\ConfiguracionLLMController;
use App\Modules\GeneracionItinerarios\Http\Controllers\GeneracionItinerarioController;
use Illuminate\Support\Facades\Route;

Route::middleware('identidad.firmada:turista')->group(function (): void {
    Route::post('/ia/itinerarios/generar', [GeneracionItinerarioController::class, 'generar'])->middleware('throttle:generacion-ia');
    Route::get('/ia/itinerarios/propuestas/{id}', [GeneracionItinerarioController::class, 'mostrar'])->whereUuid('id');
    Route::get('/ia/itinerarios/propuestas/{id}/establecimientos', [GeneracionItinerarioController::class, 'establecimientos'])->whereUuid('id');
});

// La configuración del modelo es de todo el sistema. En la versión web hay una sola empresa y la gestiona
// su administrador; en el SaaS, el administrador de la plataforma.
Route::middleware('identidad.firmada:administrador,administrador_plataforma')->group(function (): void {
    Route::get('/ia/admin/configuracion', [ConfiguracionLLMController::class, 'mostrar']);
    Route::post('/ia/admin/configuracion', [ConfiguracionLLMController::class, 'guardar']);
});
