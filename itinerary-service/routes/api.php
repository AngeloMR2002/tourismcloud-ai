<?php

use App\Modules\Preferencias\Controllers\PreferenciaController;
use Illuminate\Support\Facades\Route;

Route::middleware('identidad.firmada:turista')->group(function (): void {
    Route::get('/turista/preferencias/mia', [PreferenciaController::class, 'mia']);
    Route::put('/turista/preferencias/mia', [PreferenciaController::class, 'guardarMia']);
});

Route::prefix('admin/preferencias')->middleware('identidad.firmada:administrador')->group(function (): void {
    Route::get('/', [PreferenciaController::class, 'index']);
    Route::post('/', [PreferenciaController::class, 'store']);
    Route::get('/{id}', [PreferenciaController::class, 'show'])->where('id', '[1-9][0-9]{0,18}');
    Route::put('/{id}', [PreferenciaController::class, 'update'])->where('id', '[1-9][0-9]{0,18}');
    Route::delete('/{id}', [PreferenciaController::class, 'destroy'])->where('id', '[1-9][0-9]{0,18}');
});

Route::get('/proveedor/preferencias/recientes', [PreferenciaController::class, 'recientes'])
    ->middleware('identidad.firmada:proveedor');
