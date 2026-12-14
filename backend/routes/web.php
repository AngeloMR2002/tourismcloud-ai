<?php

use App\Modules\Actividades\Services\ClienteCatalogoActividades;
use App\Modules\Itinerarios\Services\AceptarPropuestaIA;
use App\Services\CatalogoRemoto;
use App\Services\ExchangeRateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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

// ─── Página de inicio ─────────────────────────────────────────────────────────
Route::get('/', function () {
    // La portada no debe caer con el catálogo: si no responde (5xx), se muestra sin sus datos y con un aviso.
    $catalogoDisponible = true;
    $delCatalogo = static function (callable $consulta, mixed $alternativa) use (&$catalogoDisponible): mixed {
        try {
            return $consulta();
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() < 500) {
                throw $error;
            }
            $catalogoDisponible = false;
            Log::warning('Portada sin datos del catálogo.', ['estado' => $error->getStatusCode()]);

            return $alternativa;
        }
    };

    // Organización de la empresa que opera la plataforma (EmpresaSeeder). Si no existe, el título queda genérico.
    $nombreEmpresa = rescue(
        fn () => DB::table('organizaciones')->where('id', config('app.empresa_organizacion_id'))->where('estado', 'activo')->value('nombre'),
        null,
        false,
    );

    // Fotos de las tarjetas (backend/public/images/destinations/ y home-hero/) por nombre de destino en minúsculas;
    // los destinos sin foto usan el degradado de la tarjeta. Agrega aquí la de cada destino nuevo con su crédito.
    $fotosDestinos = [
        'arequipa' => ['imagen' => 'images/home-hero/arequipa-atardecer.png', 'credito' => null],
        'puno' => ['imagen' => 'images/destinations/puno.jpg', 'credito' => ['texto' => 'Puno · De los Ordoño et al. (CC BY 3.0)', 'url' => 'https://commons.wikimedia.org/wiki/File:Panoramica_de_la_ciudad_de_Puno.jpg']],
    ];

    // Hasta seis destinos de la empresa: primero los disponibles; los inactivos se muestran como cerrados temporalmente.
    // El resto se consulta desde «Explorar todos».
    $destinosEmpresa = $delCatalogo(fn () => app(CatalogoRemoto::class)->todos('destino'), collect())
        ->map(function ($destino) use ($fotosDestinos): array {
            $foto = $fotosDestinos[mb_strtolower($destino->nombre)] ?? null;

            return [
                'id' => $destino->id,
                'nombre' => $destino->nombre,
                'region' => $destino->region ?: $destino->pais,
                'resumen' => $destino->descripcion,
                'disponible' => $destino->estado === 'activo',
                'imagen' => $foto['imagen'] ?? null,
                'credito' => $foto['credito'] ?? null,
            ];
        })
        ->sortBy([['disponible', 'desc'], ['nombre', 'asc']])
        ->take(6)
        ->values();

    $clienteCatalogo = app(ClienteCatalogoActividades::class);

    $respuestaActividades = $delCatalogo(fn () => $clienteCatalogo->listarPublicas(['page' => 1]), []);

    $origenCatalogo = rtrim((string) config('catalogo.url_publica'), '/');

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

    return view('welcome', compact('nombreEmpresa', 'destinosEmpresa', 'actividadesDestacadas', 'catalogoDisponible'));
})->name('inicio');

// ─── Rutas Globales / Vistas Base ─────────────────────────────────────────────
Route::redirect('/usuarios', '/admin/usuarios')->name('principal.usuarios');
Route::redirect('/organizaciones', '/admin/usuarios')->name('principal.organizaciones');
Route::redirect('/permisos', '/admin/usuarios')->name('principal.permisos');
