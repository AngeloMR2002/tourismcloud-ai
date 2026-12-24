<?php

use App\Modules\Actividades\Controllers\ActividadController;
use App\Modules\Actividades\Controllers\OperadorActividadController;
use App\Modules\Actividades\Controllers\OperadorActividadOpcionesController;
use App\Modules\Atractivos\Controllers\AtractivoController;
use App\Modules\Atractivos\Controllers\OperadorAtractivoController;
use App\Modules\Catalogo\Controllers\ConsultaCatalogoController;
use App\Modules\Destinos\Controllers\AdminDestinoController;
use App\Modules\Destinos\Controllers\DestinoController;
use App\Modules\Establecimientos\Controllers\EstablecimientoController;
use App\Modules\Establecimientos\Controllers\ProveedorEstablecimientoController;
use App\Modules\Rutas\Controllers\OperadorRutaController;
use App\Modules\Rutas\Controllers\RutaController;
use App\Modules\Valoraciones\Controllers\ValoracionController;
use Illuminate\Support\Facades\Route;

Route::get('/catalogo/estado', /**
 * Consultar el estado del servicio.
 *
 * @operationId catalogo.estado
 */ function () {
    return response()->json([
        'servicio' => 'catalogo',
        'estado' => 'activo',
    ]);
});

Route::get('/catalogo/destinos', [DestinoController::class, 'index'])->middleware('empresa.publica');
Route::get('/catalogo/destinos/{id}', [DestinoController::class, 'show'])->whereNumber('id')->middleware('empresa.publica');

Route::prefix('admin/destinos')->middleware(['identidad.firmada', 'administrador.activo', 'empresa.identidad'])->group(function (): void {
    $controlador = AdminDestinoController::class;
    Route::get('/', [$controlador, 'index']);
    Route::get('/{id}', [$controlador, 'show'])->whereNumber('id');
    Route::post('/', [$controlador, 'store']);
    Route::post('/cargas/portada', [$controlador, 'cargar']);
    Route::patch('/{id}', [$controlador, 'update'])->whereNumber('id');
    Route::patch('/{id}/estado', [$controlador, 'estado'])->whereNumber('id');
});

Route::get('/catalogo/atractivos', [AtractivoController::class, 'index'])->middleware('empresa.publica');
Route::get('/catalogo/atractivos/opciones', [AtractivoController::class, 'opciones'])->middleware('empresa.publica');
Route::get('/catalogo/atractivos/{id}', [AtractivoController::class, 'show'])->whereNumber('id')->middleware('empresa.publica');

Route::prefix('operador/atractivos')->middleware(['identidad.firmada', 'empresa.identidad'])->group(function (): void {
    $controlador = OperadorAtractivoController::class;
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

Route::get('/catalogo/establecimientos', [EstablecimientoController::class, 'index'])->middleware('empresa.publica');
Route::get('/catalogo/establecimientos/opciones', [EstablecimientoController::class, 'opciones'])->middleware('empresa.publica');
Route::get('/catalogo/establecimientos/{id}', [EstablecimientoController::class, 'show'])->whereNumber('id')->middleware('empresa.publica');

Route::prefix('proveedor/establecimientos')->middleware(['identidad.firmada', 'empresa.identidad'])->group(function (): void {
    $controlador = ProveedorEstablecimientoController::class;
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

Route::get('/catalogo/actividades', [ActividadController::class, 'index'])->middleware('empresa.publica');
Route::get('/catalogo/actividades/{id}', [ActividadController::class, 'show'])->whereNumber('id')->middleware('empresa.publica');

Route::get('/catalogo/rutas', [RutaController::class, 'index'])->middleware('empresa.publica');
Route::get('/catalogo/rutas/opciones', [RutaController::class, 'opciones'])->middleware('empresa.publica');
Route::get('/catalogo/rutas/{id}', [RutaController::class, 'show'])->whereNumber('id')->middleware('empresa.publica');

Route::prefix('operador/actividades')
    ->middleware(['identidad.firmada', 'operador.activo', 'empresa.identidad'])
    ->group(function (): void {
        Route::get('/destinos', [OperadorActividadOpcionesController::class, 'destinos']);
        Route::get('/categorias', [OperadorActividadOpcionesController::class, 'categorias']);
        Route::get('/', [OperadorActividadController::class, 'index']);
        Route::post('/', [OperadorActividadController::class, 'store']);
        Route::get('/{id}', [OperadorActividadController::class, 'show'])->whereNumber('id');
        Route::patch('/{id}', [OperadorActividadController::class, 'update'])->whereNumber('id');
        Route::delete('/{id}', [OperadorActividadController::class, 'destroy'])->whereNumber('id');
        Route::patch('/{id}/estado', [OperadorActividadController::class, 'toggleEstado'])->whereNumber('id');
        Route::post('/{id}/portada', [OperadorActividadController::class, 'subirPortada'])->whereNumber('id');
        Route::delete('/{id}/portada', [OperadorActividadController::class, 'quitarPortada'])->whereNumber('id');
    });
Route::prefix('operador/rutas')->middleware(['identidad.firmada', 'empresa.identidad'])->group(function (): void {
    $controlador = OperadorRutaController::class;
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

Route::get('/catalogo/valoraciones/resumenes', [ValoracionController::class, 'resumenes'])->middleware('empresa.publica');
Route::get('/catalogo/valoraciones/{tipo}/{recursoId}', [ValoracionController::class, 'show'])->middleware('empresa.publica')
    ->whereIn('tipo', ['atractivo', 'establecimiento'])->whereNumber('recursoId');
Route::get('/usuario/valoraciones/{tipo}/{recursoId}/mia', [ValoracionController::class, 'mia'])
    ->middleware('identidad.firmada')->whereIn('tipo', ['atractivo', 'establecimiento'])->whereNumber('recursoId');

Route::put('/usuario/valoraciones/{tipo}/{recursoId}', [ValoracionController::class, 'guardar'])
    ->middleware('identidad.firmada')->whereIn('tipo', ['atractivo', 'establecimiento'])->whereNumber('recursoId');
Route::delete('/usuario/valoraciones/{id}', [ValoracionController::class, 'eliminar'])
    ->middleware('identidad.firmada')->whereNumber('id');
Route::delete('/moderacion/valoraciones/{id}', [ValoracionController::class, 'moderar'])
    ->middleware(['identidad.firmada', 'administrador.activo', 'empresa.identidad'])->whereNumber('id');

Route::get('/consulta-catalogo/{tipo}', ConsultaCatalogoController::class)->middleware(['identidad.firmada', 'empresa.identidad'])->whereIn('tipo', ['destino', 'categoria', 'atractivo', 'actividad', 'establecimiento', 'ruta']);
