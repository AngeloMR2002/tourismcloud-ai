<?php

use App\Modules\GeneracionItinerarios\Http\Controllers\GeneracionItinerarioController;
use Illuminate\Support\Facades\Route;

Route::post('/ia/itinerarios/generar', [GeneracionItinerarioController::class, 'generar']);
Route::get('/ia/itinerarios/propuestas/{id}', [GeneracionItinerarioController::class, 'mostrar'])->whereUuid('id');
Route::get('/ia/itinerarios/propuestas/{id}/establecimientos', [GeneracionItinerarioController::class, 'establecimientos'])->whereUuid('id');
