<?php

use App\Http\Controllers\PortalEmpresaController;
use App\Modules\Itinerarios\Services\AceptarPropuestaIA;
use App\Services\ExchangeRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

Route::post('/api/ia/itinerarios/propuestas/{id}/aceptar', /** @operationId propuestaIA.aceptar */ function (Request $request, string $id, AceptarPropuestaIA $aceptacion): JsonResponse {
    return response()->json($aceptacion->aceptar($request, $id))->header('Cache-Control', 'private, no-store');
})->whereUuid('id');

Route::post('/preferencias/idioma', function (Request $request) {
    $validated = $request->validate([
        'locale' => ['required', Rule::in(['es', 'en'])],
    ]);

    $request->session()->put('interface_locale', $validated['locale']);

    return response()->json(['locale' => $validated['locale']])
        ->cookie('tc_locale', $validated['locale'], 60 * 24 * 365, '/', null, $request->isSecure(), false, false, 'lax');
})->name('interface.locale');

/**
 * Consultar la versión de la plataforma.
 *
 * Devuelve la versión SemVer desplegada (APP_VERSION, desde version.env en la raíz del repositorio).
 *
 * @operationId plataforma.version
 */
Route::get('/api/version', fn (): JsonResponse => response()->json([
    'nombre' => 'TourismCloud AI',
    'version' => (string) config('app.version'),
]))->name('plataforma.version');

/**
 * Consultar el tipo de cambio PEN a USD vigente (BCRP).
 *
 * @operationId tipoCambio.penUsd
 */
Route::get('/api/exchange-rate/pen-usd', function (ExchangeRateService $exchangeRates) {
    $quote = $exchangeRates->latest();

    if ($quote === null) {
        return response()->json([
            'message' => __('ui.rate_unavailable'),
        ], 503);
    }

    return response()->json([
        'base' => 'USD',
        'quote' => 'PEN',
        'rate' => $quote['rate'],
        'as_of' => $quote['as_of'],
        'stale' => $quote['stale'],
        'source' => 'BCRP / SBS, serie PD04640PD (venta)',
    ]);
})->name('exchange-rate.pen-usd');

// Política de privacidad: pública; Google la exige para publicar el inicio de sesión con Google.
Route::view('/privacidad', 'privacidad')->name('privacidad');

// ─── Portales de las empresas ─────────────────────────────────────────────────
// El portal principal lista las empresas; cada una tiene su portal en /e/{slug} con su propio catálogo.
Route::get('/', [PortalEmpresaController::class, 'index'])->name('inicio');
Route::prefix('e/{empresa}')->where(['empresa' => '[a-z0-9-]+'])->name('portal.')->group(function (): void {
    Route::get('/', [PortalEmpresaController::class, 'portada'])->name('inicio');
    Route::get('/logo', [PortalEmpresaController::class, 'logo'])->name('logo');
});

// Las direcciones del catálogo anteriores a los portales siguen funcionando: van al portal de la empresa inicial.
Route::get('/catalogo/{resto?}', [PortalEmpresaController::class, 'redirigirCatalogoAntiguo'])
    ->where('resto', '.*')->name('catalogo.antiguo');

// ─── Rutas Globales / Vistas Base ─────────────────────────────────────────────
Route::redirect('/usuarios', '/admin/usuarios')->name('principal.usuarios');
Route::redirect('/organizaciones', '/admin/usuarios')->name('principal.organizaciones');
Route::redirect('/permisos', '/admin/usuarios')->name('principal.permisos');
