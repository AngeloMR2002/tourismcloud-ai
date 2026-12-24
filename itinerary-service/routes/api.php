<?php

use App\Modules\Itinerarios\Controllers\ItinerarioController;
use App\Modules\Itinerarios\Controllers\ItinerarioEmpresaController;
use App\Modules\Itinerarios\Controllers\ItinerarioItemController;
use App\Modules\Preferencias\Controllers\PreferenciaController;
use Illuminate\Support\Facades\Route;

Route::middleware('identidad.firmada:turista')->group(function (): void {
    Route::get('/turista/preferencias/mia', [PreferenciaController::class, 'mia']);
    Route::put('/turista/preferencias/mia', [PreferenciaController::class, 'guardarMia']);
    Route::get('/turista/contexto-generacion', [PreferenciaController::class, 'contextoGeneracion']);
});

// El administrador de una empresa solo ve las preferencias ligadas a itinerarios de su empresa.
Route::prefix('admin/preferencias')->middleware('identidad.firmada:administrador,administrador_plataforma')->group(function (): void {
    Route::get('/', [PreferenciaController::class, 'index']);
    Route::get('/{id}', [PreferenciaController::class, 'show'])->where('id', '[1-9][0-9]{0,18}');
    Route::put('/{id}', [PreferenciaController::class, 'update'])->where('id', '[1-9][0-9]{0,18}');
    Route::delete('/{id}', [PreferenciaController::class, 'destroy'])->where('id', '[1-9][0-9]{0,18}');
});

// Las preferencias son del turista, no de una empresa: solo la plataforma las crea por él.
Route::post('/admin/preferencias', [PreferenciaController::class, 'store'])
    ->middleware('identidad.firmada:administrador_plataforma');

Route::get('/proveedor/preferencias/recientes', [PreferenciaController::class, 'recientes'])
    ->middleware('identidad.firmada:proveedor');

Route::prefix('turista/itinerarios')->middleware('identidad.firmada:turista')->group(function (): void {
    Route::get('/', [ItinerarioController::class, 'index']);
    Route::post('/', [ItinerarioController::class, 'store']);
    Route::post('/propuestas/aceptar', [ItinerarioController::class, 'aceptarPropuesta']);
    Route::get('/agenda', [ItinerarioController::class, 'agenda']);
    Route::get('/resumen', [ItinerarioController::class, 'resumen']);
    Route::get('/opciones', [ItinerarioController::class, 'opciones']);
    Route::get('/{id}', [ItinerarioController::class, 'show'])->whereNumber('id');
    Route::delete('/{id}', [ItinerarioController::class, 'destroy'])->whereNumber('id');
    Route::post('/{id}/envio', [ItinerarioController::class, 'enviar'])->whereNumber('id');
    Route::delete('/{id}/envio', [ItinerarioController::class, 'retirar'])->whereNumber('id');
    Route::post('/{id}/items', [ItinerarioItemController::class, 'store'])->whereNumber('id');
    Route::put('/{id}/items/{itemId}', [ItinerarioItemController::class, 'update'])->whereNumber(['id', 'itemId']);
    Route::delete('/{id}/items/{itemId}', [ItinerarioItemController::class, 'destroy'])->whereNumber(['id', 'itemId']);
});

Route::get('/admin/itinerarios/resumen', [ItinerarioController::class, 'resumen'])
    ->middleware('identidad.firmada:administrador,administrador_plataforma');

Route::prefix('empresa/itinerarios')->middleware('identidad.firmada:operador_turistico,administrador')->group(function (): void {
    Route::get('/calendario', [ItinerarioEmpresaController::class, 'calendario']);
    Route::get('/{id}', [ItinerarioEmpresaController::class, 'show'])->whereNumber('id');
    Route::patch('/{id}/atendido', [ItinerarioEmpresaController::class, 'atender'])->whereNumber('id');
    Route::patch('/{id}/cancelacion', [ItinerarioEmpresaController::class, 'cancelar'])->whereNumber('id');
});
