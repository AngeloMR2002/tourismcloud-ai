<?php

use App\Modules\GeneracionItinerarios\Http\Controllers\ConfiguracionLLMController;
use App\Modules\GeneracionItinerarios\Http\Controllers\GeneracionItinerarioController;
use Illuminate\Support\Facades\Route;

Route::post('/ia/itinerarios/generar', [GeneracionItinerarioController::class, 'generar']);
Route::get('/ia/itinerarios/propuestas/{id}', [GeneracionItinerarioController::class, 'mostrar'])->whereUuid('id');
Route::get('/ia/itinerarios/propuestas/{id}/establecimientos', [GeneracionItinerarioController::class, 'establecimientos'])->whereUuid('id');
Route::get('/ia/admin/configuracion', [ConfiguracionLLMController::class, 'mostrar']);
Route::post('/ia/admin/configuracion', [ConfiguracionLLMController::class, 'guardar']);
