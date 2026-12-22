<?php

namespace App\Http\Controllers;

use App\Modules\Actividades\Services\ClienteCatalogoActividades;
use App\Services\CatalogoRemoto;
use App\Services\DirectorioEmpresas;
use App\Services\EmpresaPortal;
use App\Services\PortalActual;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Portal de la empresa (/e/{slug}): portada, logo y la redirección de las direcciones del catálogo
 * anteriores al portal. La raíz (/) lleva a la portada de la empresa.
 */
class PortalEmpresaController extends Controller
{
    /**
     * Fotos de respaldo de las tarjetas (public/images/destinations/ y home-hero/) por nombre de destino en
     * minúsculas, para los destinos sin portada propia. Sin ninguna de las dos, la tarjeta usa su degradado.
     *
     * @var array<string, array{imagen: string, credito: array{texto: string, url: string}|null}>
     */
    private const array FOTOS_DESTINOS = [
        'arequipa' => ['imagen' => 'images/home-hero/arequipa-atardecer.png', 'credito' => null],
        'puno' => ['imagen' => 'images/destinations/puno.jpg', 'credito' => ['texto' => 'Puno · De los Ordoño et al. (CC BY 3.0)', 'url' => 'https://commons.wikimedia.org/wiki/File:Panoramica_de_la_ciudad_de_Puno.jpg']],
    ];

    private bool $catalogoDisponible = true;

    /** El sistema tiene una sola empresa: la raíz lleva a su portada. */
    public function index(DirectorioEmpresas $directorio, PortalActual $portal): RedirectResponse
    {
        $empresa = $directorio->porId((int) config('app.empresa_organizacion_id')) ?? $portal->empresa();
        abort_if($empresa === null, 404);

        return redirect()->route('portal.inicio', ['empresa' => $empresa->slug]);
    }

    public function portada(PortalActual $portal): View
    {
        /** @var EmpresaPortal $empresa */
        $empresa = $portal->empresa();

        return view('welcome', [
            'nombreEmpresa' => $empresa->nombre,
            'destinosEmpresa' => $this->destinosEmpresa(),
            'actividadesDestacadas' => $this->actividadesDestacadas(),
            'catalogoDisponible' => $this->catalogoDisponible,
        ]);
    }

    /** Sirve el logo desde el disco configurado (local o Cloud Storage), sin exponer la ruta interna. */
    public function logo(PortalActual $portal): Response
    {
        $ruta = $portal->empresa()?->logoRuta;
        $disco = Storage::disk(config('app.empresas_disco'));
        abort_if($ruta === null || ! $disco->exists($ruta), 404);

        return $disco->response($ruta, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function redirigirCatalogoAntiguo(Request $request, PortalActual $portal, ?string $resto = null): RedirectResponse
    {
        $empresa = app(DirectorioEmpresas::class)->porId((int) config('app.empresa_organizacion_id')) ?? $portal->empresa();
        abort_if($empresa === null, 404);
        $destino = '/e/'.$empresa->slug.'/catalogo'.($resto === null || $resto === '' ? '' : '/'.$resto);
        $consulta = $request->getQueryString();

        return redirect($destino.($consulta === null ? '' : '?'.$consulta), 301);
    }

    /** La portada no debe caer con el catálogo: si no responde (5xx), se muestra sin sus datos y con un aviso. */
    private function delCatalogo(callable $consulta, mixed $alternativa): mixed
    {
        try {
            return $consulta();
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() < 500) {
                throw $error;
            }
            $this->catalogoDisponible = false;
            Log::warning('Portada sin datos del catálogo.', ['estado' => $error->getStatusCode()]);

            return $alternativa;
        }
    }

    /**
     * Hasta seis destinos de la empresa: primero los disponibles; los inactivos se muestran como cerrados
     * temporalmente. El resto se consulta desde «Explorar todos».
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function destinosEmpresa(): Collection
    {
        return $this->delCatalogo(fn () => app(CatalogoRemoto::class)->todos('destino'), collect())
            ->map(function ($destino): array {
                // La portada que sube la empresa tiene prioridad sobre la foto de respaldo.
                $foto = $destino->portada_url ? ['imagen' => $destino->portada_url, 'credito' => null]
                    : (self::FOTOS_DESTINOS[mb_strtolower($destino->nombre)] ?? null);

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
    }

    /** @return Collection<int, object> */
    private function actividadesDestacadas(): Collection
    {
        $respuesta = $this->delCatalogo(fn () => app(ClienteCatalogoActividades::class)->listarPublicas(['page' => 1]), []);
        $origenCatalogo = rtrim((string) config('catalogo.url_publica'), '/');

        return collect($respuesta['data'] ?? [])
            ->take(6)
            ->map(static function (array $registro) use ($origenCatalogo): object {
                $actividad = (object) $registro;
                $actividad->destino = isset($registro['destino']) && is_array($registro['destino'])
                    ? (object) $registro['destino']
                    : null;
                $actividad->portada_url = self::portadaSegura($registro['portada_url'] ?? null, $origenCatalogo);

                return $actividad;
            })
            ->values();
    }

    /** Solo se muestran portadas del propio catálogo o servidas por HTTPS. */
    private static function portadaSegura(mixed $portada, string $origenCatalogo): ?string
    {
        if (! is_string($portada)) {
            return null;
        }

        if (str_starts_with($portada, '/storage/')) {
            return $origenCatalogo.$portada;
        }

        if (filter_var($portada, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $esquema = parse_url($portada, PHP_URL_SCHEME);
        $origen = $esquema.'://'.parse_url($portada, PHP_URL_HOST);
        $puerto = parse_url($portada, PHP_URL_PORT);
        if ($puerto !== null) {
            $origen .= ':'.$puerto;
        }

        return $esquema === 'https' || $origen === $origenCatalogo ? $portada : null;
    }
}
