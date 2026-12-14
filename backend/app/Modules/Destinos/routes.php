<?php

use App\Modules\Destinos\Http\Controllers\DestinoController;
use Illuminate\Support\Facades\Route;

// El administrador de la plataforma consulta los destinos de todas las empresas; cada empresa gestiona los suyos.
Route::middleware(['auth', 'role:administrador,administrador_plataforma'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('destinos', [DestinoController::class, 'index'])->name('destinos.index');
});

Route::middleware(['auth', 'role:administrador'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('destinos', DestinoController::class)->except(['index', 'show', 'destroy']);

    Route::patch('/destinos/{destino}/toggle-estado', [DestinoController::class, 'toggleEstado'])
        ->name('destinos.toggle-estado');
});
