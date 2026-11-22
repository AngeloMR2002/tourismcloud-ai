<?php

use App\Modules\SolicitudesIA\Http\Controllers\SolicitudIAController;
use Illuminate\Support\Facades\Route;

// Rutas preparadas para registrar y consultar solicitudes de IA.
// Su activación requiere un middleware de autenticación verificado.

Route::middleware(['api', 'auth.servicio'])->group(function () {
    Route::post('/solicitudes-ia', [
        SolicitudIAController::class,
        'store',
    ])->name('solicitudes-ia.store');

    Route::get('/solicitudes-ia/{id}', [
        SolicitudIAController::class,
        'show',
    ])->name('solicitudes-ia.show');
});
