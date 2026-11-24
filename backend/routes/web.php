<?php

use App\Modules\Actividades\Services\ClienteCatalogoActividades;
use App\Modules\Itinerarios\Services\AceptarPropuestaIA;
use App\Services\CatalogoRemoto;
use App\Services\ClienteItinerary;
use App\Services\ExchangeRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

Route::get('/api/ia/contexto-administrador', function (ClienteItinerary $cliente): JsonResponse {
    $usuario = $cliente->usuario();
    abort_unless($usuario->isAdministrador(), 403);

    return response()->json(['data' => [
        'usuario_id' => (string) $usuario->getAuthIdentifier(),
        'rol' => $usuario->rol,
    ]])->header('Cache-Control', 'private, no-store');
});

Route::post('/api/ia/itinerarios/propuestas/{id}/aceptar', function (Request $request, string $id, AceptarPropuestaIA $aceptacion): JsonResponse {
    return response()->json($aceptacion->aceptar($request, $id))->header('Cache-Control', 'private, no-store');
})->whereUuid('id');

Route::get('/api/ia/contexto-turista', function (ClienteItinerary $cliente): JsonResponse {
    $turista = $cliente->usuario();
    abort_unless($turista->isTurista(), 403);

    $contexto = $cliente->enviar('GET', '/api/turista/contexto-generacion')['data'] ?? null;
    abort_unless(is_array($contexto), 503);

    return response()->json(['data' => [
        'identidad' => [
            'usuario_id' => (string) $turista->getAuthIdentifier(),
            'organizacion_id' => $turista->organizacion_id === null ? null : (string) $turista->organizacion_id,
        ],
        'preferencias' => $contexto['preferencias'],
        'reglas_composicion' => $contexto['reglas_composicion'],
    ]])->header('Cache-Control', 'private, no-store');
});

Route::post('/preferencias/idioma', function (Request $request) {
    $validated = $request->validate([
        'locale' => ['required', Rule::in(['es', 'en'])],
    ]);

    $request->session()->put('interface_locale', $validated['locale']);

    return response()->json(['locale' => $validated['locale']])
        ->cookie('tc_locale', $validated['locale'], 60 * 24 * 365, '/', null, $request->isSecure(), false, false, 'lax');
})->name('interface.locale');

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

// ─── Página de inicio ─────────────────────────────────────────────────────────
Route::get('/', function () {
    $destinosActivos = app(CatalogoRemoto::class)->todos('destino', ['activos' => 1])->keyBy(fn ($destino) => mb_strtolower($destino->nombre));

    $ciudadesDestacadas = collect([
        ['nombre' => 'Lima', 'region' => __('home.lima_region'), 'resumen' => __('home.lima_summary'), 'imagen' => 'images/destinations/lima.jpg'],
        ['nombre' => 'Cusco', 'region' => __('home.cusco_region'), 'resumen' => __('home.cusco_summary'), 'imagen' => 'images/destinations/cusco.jpg'],
        ['nombre' => 'Arequipa', 'region' => __('home.arequipa_region'), 'resumen' => __('home.arequipa_summary'), 'imagen' => 'images/home-hero/arequipa-atardecer.png'],
        ['nombre' => 'Puno', 'region' => __('home.puno_region'), 'resumen' => __('home.puno_summary'), 'imagen' => 'images/destinations/puno.jpg'],
        ['nombre' => 'Trujillo', 'region' => __('home.trujillo_region'), 'resumen' => __('home.trujillo_summary'), 'imagen' => 'images/destinations/trujillo.jpg'],
        ['nombre' => 'Iquitos', 'region' => __('home.iquitos_region'), 'resumen' => __('home.iquitos_summary'), 'imagen' => 'images/destinations/iquitos.jpg'],
    ])->map(function (array $ciudad) use ($destinosActivos): array {
        $ciudad['destino_id'] = $destinosActivos->get(mb_strtolower($ciudad['nombre']))?->id;

        return $ciudad;
    });

    $clienteCatalogo = app(ClienteCatalogoActividades::class);

    $respuestaActividades = $clienteCatalogo->listarPublicas([
        'page' => 1,
    ]);

    $origenCatalogo = rtrim((string) config('catalogo.url'), '/');

    $actividadesDestacadas = collect($respuestaActividades['data'] ?? [])
        ->take(6)
        ->map(static function (array $registro) use ($origenCatalogo): object {
            $actividad = (object) $registro;

            $actividad->destino = isset($registro['destino'])
                && is_array($registro['destino'])
                ? (object) $registro['destino']
                : null;

            $portada = $registro['portada_url'] ?? null;
            $actividad->portada_url = null;

            if (
                is_string($portada)
                && str_starts_with($portada, '/storage/')
            ) {
                $actividad->portada_url = $origenCatalogo.$portada;
            } elseif (
                is_string($portada)
                && filter_var($portada, FILTER_VALIDATE_URL)
            ) {
                $esHttps = parse_url($portada, PHP_URL_SCHEME) === 'https';

                $origenPortada = parse_url($portada, PHP_URL_SCHEME)
                    .'://'.parse_url($portada, PHP_URL_HOST);

                $puertoPortada = parse_url($portada, PHP_URL_PORT);

                if ($puertoPortada !== null) {
                    $origenPortada .= ':'.$puertoPortada;
                }

                if ($esHttps || $origenPortada === $origenCatalogo) {
                    $actividad->portada_url = $portada;
                }
            }

            return $actividad;
        })
        ->values();

    return view('welcome', compact('ciudadesDestacadas', 'actividadesDestacadas'));
})->name('inicio');

// ─── Rutas Globales / Vistas Base ─────────────────────────────────────────────
Route::redirect('/usuarios', '/admin/usuarios')->name('principal.usuarios');
Route::redirect('/organizaciones', '/admin/usuarios')->name('principal.organizaciones');
Route::redirect('/permisos', '/admin/usuarios')->name('principal.permisos');
