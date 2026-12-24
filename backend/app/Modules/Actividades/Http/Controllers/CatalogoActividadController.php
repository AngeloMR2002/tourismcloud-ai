<?php

namespace App\Modules\Actividades\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Actividades\Http\Requests\FiltroCatalogoActividadRequest;
use App\Modules\Actividades\Services\ClienteCatalogoActividades;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class CatalogoActividadController extends Controller
{
    public function __construct(
        protected ClienteCatalogoActividades $clienteCatalogo,
    ) {}

    public function index(FiltroCatalogoActividadRequest $request): View
    {
        $filtros = array_filter(
            $request->validated(),
            static fn ($valor): bool => $valor !== null && $valor !== ''
        );

        $respuesta = $this->clienteCatalogo->listarPublicas($filtros);

        $registros = collect($respuesta['data'] ?? [])
            ->map(static function (array $registro): object {
                return self::convertirActividad($registro);
            });

        $actividades = new LengthAwarePaginator(
            $registros,
            (int) ($respuesta['total'] ?? 0),
            (int) ($respuesta['per_page'] ?? 15),
            (int) ($respuesta['current_page'] ?? 1),
            [
                'path' => route('catalogo.actividades.index'),
                'query' => $request->query(),
            ]
        );

        $destinos = $this->obtenerDestinosPublicos();

        return view(
            'actividades::catalogo.index',
            compact('actividades', 'destinos', 'filtros')
        );
    }

    public function show(string $actividad): View
    {
        $registro = $this->clienteCatalogo->obtenerPublica($actividad);

        $actividad = self::convertirActividad($registro);

        return view(
            'actividades::catalogo.show',
            compact('actividad')
        );
    }

    private static function convertirActividad(array $registro): object
    {
        $actividad = (object) $registro;
        $actividad->horarios = $registro['horarios'] ?? [];
        $actividad->horarios_configurados = (bool) ($registro['horarios_configurados'] ?? false);

        $actividad->destino = isset($registro['destino'])
            && is_array($registro['destino'])
                ? (object) $registro['destino']
                : null;

        $portada = $registro['portada_url'] ?? null;
        $origen = rtrim((string) config('catalogo.url_publica'), '/');

        $actividad->portada_url = null;

        if (is_string($portada) && str_starts_with($portada, '/storage/')) {
            $actividad->portada_url = $origen.$portada;
        } elseif (
            is_string($portada)
            && filter_var($portada, FILTER_VALIDATE_URL)
        ) {
            $origenPortada = parse_url($portada, PHP_URL_SCHEME)
                .'://'.parse_url($portada, PHP_URL_HOST);

            $puertoPortada = parse_url($portada, PHP_URL_PORT);

            if ($puertoPortada !== null) {
                $origenPortada .= ':'.$puertoPortada;
            }

            if (
                parse_url($portada, PHP_URL_SCHEME) === 'https'
                || $origenPortada === $origen
            ) {
                $actividad->portada_url = $portada;
            }
        }

        return $actividad;
    }

    private function obtenerDestinosPublicos(): Collection
    {
        $destinos = collect();

        // Límite defensivo para evitar consultas HTTP ilimitadas.
        for ($pagina = 1; $pagina <= 20; $pagina++) {
            $respuesta = $this->clienteCatalogo->destinosPublicos($pagina);

            foreach ($respuesta['data'] ?? [] as $registro) {
                if (! is_array($registro)) {
                    continue;
                }

                if (($registro['estado'] ?? null) !== 'activo') {
                    continue;
                }

                $destinos->push((object) $registro);
            }

            $ultimaPagina = (int) ($respuesta['last_page'] ?? 1);

            if ($pagina >= $ultimaPagina) {
                break;
            }
        }

        return $destinos
            ->unique('id')
            ->sortBy('nombre')
            ->values();
    }
}
