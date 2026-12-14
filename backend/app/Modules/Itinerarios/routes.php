<?php

use App\Modules\Itinerarios\Http\Controllers\ConfiguracionLLMController;
use App\Modules\Itinerarios\Http\Controllers\ItinerarioController;
use App\Modules\Itinerarios\Http\Controllers\ItinerarioItemController;
use App\Modules\Itinerarios\Http\Controllers\ItinerarioPersonalizadoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:administrador_plataforma'])->prefix('plataforma/ia/configuracion')->name('plataforma.ia.configuracion.')
    ->group(function (): void {
        Route::get('/', [ConfiguracionLLMController::class, 'editar'])->name('editar');
        Route::post('/', [ConfiguracionLLMController::class, 'guardar'])->name('guardar');
    });

Route::middleware(['auth', 'role:turista'])->prefix('itinerarios')->name('itinerarios.')
    ->where(['itinerario' => '[1-9][0-9]{0,18}', 'item' => '[1-9][0-9]{0,18}'])->group(function (): void {
        Route::get('/', [ItinerarioController::class, 'index'])->name('index');
        Route::get('/crear', [ItinerarioController::class, 'create'])->name('create');
        Route::get('/personalizado/{propuesta?}', [ItinerarioPersonalizadoController::class, 'index'])->whereUuid('propuesta')->name('personalizado');
        Route::post('/personalizado', [ItinerarioPersonalizadoController::class, 'generar'])->name('personalizado.generar');
        Route::post('/personalizado/{propuesta}/confirmar', [ItinerarioPersonalizadoController::class, 'confirmar'])->whereUuid('propuesta')->name('personalizado.confirmar');
        Route::delete('/personalizado/{propuesta}', [ItinerarioPersonalizadoController::class, 'descartar'])->whereUuid('propuesta')->name('personalizado.descartar');
        Route::post('/', [ItinerarioController::class, 'store'])->name('store');
        Route::get('/{itinerario}', [ItinerarioController::class, 'show'])->name('show');
        Route::delete('/{itinerario}', [ItinerarioController::class, 'destroy'])->name('destroy');

        Route::post('/{itinerario}/items', [ItinerarioItemController::class, 'store'])->name('items.store');
        Route::put('/{itinerario}/items/{item}', [ItinerarioItemController::class, 'update'])->name('items.update');
        Route::delete('/{itinerario}/items/{item}', [ItinerarioItemController::class, 'destroy'])->name('items.destroy');
    });
