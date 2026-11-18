<?php

use App\Modules\Destinos\Controllers\AdminDestinoController;
use Illuminate\Support\Facades\Route;

Route::get('/catalogo/estado', function () {
    return response()->json([
        'servicio' => 'catalogo',
        'estado' => 'activo',
    ]);
});

Route::get('/catalogo/destinos', [\App\Modules\Destinos\Controllers\DestinoController::class, 'index']);
Route::get('/catalogo/destinos/{id}', [\App\Modules\Destinos\Controllers\DestinoController::class, 'show'])->whereNumber('id');

Route::prefix('admin/destinos')->middleware('identidad.firmada')->group(function (): void {
    $controlador = AdminDestinoController::class;
    Route::get('/', [$controlador, 'index']);
    Route::get('/{id}', [$controlador, 'show'])->whereNumber('id');
    Route::post('/', [$controlador, 'store']);
    Route::patch('/{id}', [$controlador, 'update'])->whereNumber('id');
    Route::patch('/{id}/estado', [$controlador, 'estado'])->whereNumber('id');
});

Route::get('/catalogo/atractivos', [\App\Modules\Atractivos\Controllers\AtractivoController::class, 'index']);
Route::get('/catalogo/atractivos/opciones', [\App\Modules\Atractivos\Controllers\AtractivoController::class, 'opciones']);
Route::get('/catalogo/atractivos/{id}', [\App\Modules\Atractivos\Controllers\AtractivoController::class, 'show'])->whereNumber('id');

Route::prefix('operador/atractivos')->middleware('identidad.firmada')->group(function (): void {
    $controlador = \App\Modules\Atractivos\Controllers\OperadorAtractivoController::class;
    Route::get('/', [$controlador, 'index']);
    Route::get('/opciones', [$controlador, 'opciones']);
    Route::get('/{id}', [$controlador, 'show'])->whereNumber('id');
    Route::post('/cargas/{tipo}', [$controlador, 'cargar'])->whereIn('tipo', ['portada', 'galeria']);
    Route::post('/', [$controlador, 'store']);
    Route::patch('/{id}', [$controlador, 'update'])->whereNumber('id');
    Route::patch('/{id}/estado', [$controlador, 'estado'])->whereNumber('id');
    Route::delete('/{id}', [$controlador, 'destroy'])->whereNumber('id');
    Route::post('/{id}/portada', [$controlador, 'portada'])->whereNumber('id');
    Route::post('/{id}/imagenes', [$controlador, 'imagenes'])->whereNumber('id');
    Route::delete('/{id}/imagenes/{imagenId}', [$controlador, 'eliminarImagen'])->whereNumber(['id', 'imagenId']);
});

Route::get('/catalogo/establecimientos', [\App\Modules\Establecimientos\Controllers\EstablecimientoController::class, 'index']);
Route::get('/catalogo/establecimientos/opciones', [\App\Modules\Establecimientos\Controllers\EstablecimientoController::class, 'opciones']);
Route::get('/catalogo/establecimientos/{id}', [\App\Modules\Establecimientos\Controllers\EstablecimientoController::class, 'show'])->whereNumber('id');

Route::prefix('proveedor/establecimientos')->middleware('identidad.firmada')->group(function (): void {
    $controlador = \App\Modules\Establecimientos\Controllers\ProveedorEstablecimientoController::class;
    Route::get('/', [$controlador, 'index']);
    Route::get('/opciones', [$controlador, 'opciones']);
    Route::get('/{id}', [$controlador, 'show'])->whereNumber('id');
    Route::post('/cargas/{tipo}', [$controlador, 'cargar'])->whereIn('tipo', ['portada', 'galeria']);
    Route::post('/', [$controlador, 'store']);
    Route::patch('/{id}', [$controlador, 'update'])->whereNumber('id');
    Route::patch('/{id}/estado', [$controlador, 'estado'])->whereNumber('id');
    Route::delete('/{id}', [$controlador, 'destroy'])->whereNumber('id');
    Route::post('/{id}/portada', [$controlador, 'portada'])->whereNumber('id');
    Route::post('/{id}/imagenes', [$controlador, 'imagenes'])->whereNumber('id');
    Route::delete('/{id}/imagenes/{imagenId}', [$controlador, 'eliminarImagen'])->whereNumber(['id', 'imagenId']);
});

Route::get('/catalogo/actividades', [\App\Modules\Actividades\Controllers\ActividadController::class, 'index']);
Route::get('/catalogo/actividades/{id}', [\App\Modules\Actividades\Controllers\ActividadController::class, 'show'])->whereNumber('id');

Route::get('/catalogo/rutas', [\App\Modules\Rutas\Controllers\RutaController::class, 'index']);
Route::get('/catalogo/rutas/opciones', [\App\Modules\Rutas\Controllers\RutaController::class, 'opciones']);
Route::get('/catalogo/rutas/{id}', [\App\Modules\Rutas\Controllers\RutaController::class, 'show'])->whereNumber('id');

Route::prefix('operador/actividades')
    ->middleware(['identidad.firmada', 'operador.activo'])
    ->group(function (): void {
        Route::get('/destinos', [\App\Modules\Actividades\Controllers\OperadorActividadOpcionesController::class, 'destinos']);
        Route::get('/categorias', [\App\Modules\Actividades\Controllers\OperadorActividadOpcionesController::class, 'categorias']);
        Route::get('/', [\App\Modules\Actividades\Controllers\OperadorActividadController::class, 'index']);
        Route::post('/', [\App\Modules\Actividades\Controllers\OperadorActividadController::class, 'store']);
        Route::get('/{id}', [\App\Modules\Actividades\Controllers\OperadorActividadController::class, 'show'])->whereNumber('id');
        Route::patch('/{id}', [\App\Modules\Actividades\Controllers\OperadorActividadController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [\App\Modules\Actividades\Controllers\OperadorActividadController::class, 'destroy'])->whereNumber('id');
        Route::patch('/{id}/estado', [\App\Modules\Actividades\Controllers\OperadorActividadController::class, 'toggleEstado'])->whereNumber('id');
        Route::post('/{id}/portada', [\App\Modules\Actividades\Controllers\OperadorActividadController::class, 'subirPortada'])->whereNumber('id');
        Route::delete('/{id}/portada', [\App\Modules\Actividades\Controllers\OperadorActividadController::class, 'quitarPortada'])->whereNumber('id');
    });
Route::prefix('operador/rutas')->middleware('identidad.firmada')->group(function (): void {
    $controlador = \App\Modules\Rutas\Controllers\OperadorRutaController::class;
    Route::post('/cargas/portada', [$controlador, 'cargar']);
    Route::post('/', [$controlador, 'store']);
    Route::patch('/{id}', [$controlador, 'update'])->whereNumber('id');
    Route::patch('/{id}/estado', [$controlador, 'estado'])->whereNumber('id');
    Route::delete('/{id}', [$controlador, 'destroy'])->whereNumber('id');
    Route::get('/', [$controlador, 'index']);
    Route::get('/opciones', [$controlador, 'opciones']);
    Route::get('/{id}/opciones', [$controlador, 'opciones'])->whereNumber('id');
    Route::get('/{id}', [$controlador, 'show'])->whereNumber('id');
});


Route::get('/catalogo/valoraciones/resumenes', [\App\Modules\Valoraciones\Controllers\ValoracionController::class, 'resumenes']);
Route::get('/catalogo/valoraciones/{tipo}/{recursoId}', [\App\Modules\Valoraciones\Controllers\ValoracionController::class, 'show'])
    ->whereIn('tipo', ['atractivo', 'establecimiento'])->whereNumber('recursoId');
Route::get('/usuario/valoraciones/{tipo}/{recursoId}/mia', [\App\Modules\Valoraciones\Controllers\ValoracionController::class, 'mia'])
    ->middleware('identidad.firmada')->whereIn('tipo', ['atractivo', 'establecimiento'])->whereNumber('recursoId');


Route::put('/usuario/valoraciones/{tipo}/{recursoId}', [\App\Modules\Valoraciones\Controllers\ValoracionController::class, 'guardar'])
    ->middleware('identidad.firmada')->whereIn('tipo', ['atractivo', 'establecimiento'])->whereNumber('recursoId');
Route::delete('/usuario/valoraciones/{id}', [\App\Modules\Valoraciones\Controllers\ValoracionController::class, 'eliminar'])
    ->middleware('identidad.firmada')->whereNumber('id');
Route::delete('/moderacion/valoraciones/{id}', [\App\Modules\Valoraciones\Controllers\ValoracionController::class, 'moderar'])
    ->middleware('identidad.firmada')->whereNumber('id');

Route::get('/consulta-catalogo/{tipo}', \App\Modules\Catalogo\Controllers\ConsultaCatalogoController::class)->middleware('identidad.firmada')->whereIn('tipo', ['destino', 'categoria', 'atractivo', 'actividad', 'establecimiento', 'ruta']);
