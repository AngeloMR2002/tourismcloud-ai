<?php

namespace App\Modules\Actividades\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Actividades\Http\Requests\ActividadRequest;
use App\Modules\Actividades\Http\Requests\FiltroOperadorActividadRequest;
use App\Modules\Actividades\Services\ClienteCatalogoActividades;
use App\Modules\Actividades\Services\DatosActualizacionActividadCatalogo;
use App\Modules\Actividades\Services\DatosEdicionActividadCatalogo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class OperadorActividadController extends Controller
{
    public function __construct(
        protected ClienteCatalogoActividades $clienteCatalogo,
    ) {}

    public function index(FiltroOperadorActividadRequest $request): View
    {
        $filtros = array_filter(
            $request->validated(),
            static fn ($valor): bool => $valor !== null && $valor !== ''
        );

        $respuesta = $this->clienteCatalogo->listarDelOperador(
            $request,
            $filtros
        );

        $registros = collect($respuesta['data'] ?? [])
            ->map(static function (array $registro): object {
                $actividad = (object) $registro;

                $actividad->destino = isset($registro['destino'])
                    && is_array($registro['destino'])
                    ? (object) $registro['destino']
                    : null;

                $actividad->portada_url = self::resolverPortadaCatalogo(
                    $registro['portada_url'] ?? null
                );

                return $actividad;
            });

        $actividades = new LengthAwarePaginator(
            $registros,
            (int) ($respuesta['total'] ?? 0),
            (int) ($respuesta['per_page'] ?? 15),
            (int) ($respuesta['current_page'] ?? 1),
            [
                'path' => route('operador.actividades.index'),
                'query' => $request->query(),
            ]
        );

        $destinos = collect($this->clienteCatalogo->destinos($request))
            ->map(static fn (array $destino): object => (object) $destino);

        return view(
            'actividades::operador.index',
            compact('actividades', 'destinos', 'filtros')
        );
    }

    public function create(Request $request): View
    {
        $destinos = collect($this->clienteCatalogo->destinos($request))
            ->filter(
                static fn (array $destino): bool =>
                    ($destino['estado'] ?? null) === 'activo'
            )
            ->map(static fn (array $destino): object => (object) $destino)
            ->values();

        $categorias = collect($this->clienteCatalogo->categorias($request))
            ->map(static fn (array $categoria): object => (object) $categoria)
            ->values();

        return view(
            'actividades::operador.create',
            compact('destinos', 'categorias')
        );
    }

    public function store(ActividadRequest $request): RedirectResponse
    {
        $datos = $request->safe()->except([
            'imagen_portada',
            'quitar_portada',
        ]);

        $datos['categorias'] = $datos['categorias'] ?? [];

        $datos = app(DatosActualizacionActividadCatalogo::class)
            ->preparar($datos);

        $actividad = $this->clienteCatalogo->crear($request, $datos);

        if ($request->hasFile('imagen_portada')) {
            try {
                $this->clienteCatalogo->subirPortada(
                    $request,
                    $actividad['id'],
                    $request->file('imagen_portada')
                );
            } catch (\Throwable $exception) {
                report($exception);

                return redirect()
                    ->route('operador.actividades.edit', $actividad['id'])
                    ->with(
                        'advertencia',
                        'La actividad se creó correctamente, pero no se pudo guardar '
                        .'la imagen de portada. Puedes volver a subirla desde la edición.'
                    );
            }
        }

        return redirect()
            ->route('operador.actividades.index')
            ->with(
                'exito',
                __('operator.activity_created', [
                    'name' => $actividad['nombre'],
                ])
            );
    }

    public function edit(
        Request $request,
        string $actividad
    ): View {
        $datos = app(DatosEdicionActividadCatalogo::class)
            ->obtener($request, $actividad);

        $datos['actividad']->portada_url = self::resolverPortadaCatalogo(
            $datos['actividad']->portada_url ?? null
        );

        return view('actividades::operador.edit', $datos);
    }

    public function update(
        ActividadRequest $request,
        string $actividad
    ): RedirectResponse {
        $datos = $request->safe()->except([
            'imagen_portada',
            'quitar_portada',
        ]);

        $datos['categorias'] = $datos['categorias'] ?? [];

        $datos = app(DatosActualizacionActividadCatalogo::class)
            ->preparar($datos);

        $actualizada = $this->clienteCatalogo->actualizar(
            $request,
            $actividad,
            $datos
        );

        try {
            if ($request->hasFile('imagen_portada')) {
                $this->clienteCatalogo->subirPortada(
                    $request,
                    $actividad,
                    $request->file('imagen_portada')
                );
            } elseif ($request->boolean('quitar_portada')) {
                $this->clienteCatalogo->quitarPortada(
                    $request,
                    $actividad
                );
            }
        } catch (\Throwable $exception) {
            report($exception);

            return redirect()
                ->route('operador.actividades.edit', $actividad)
                ->with(
                    'advertencia',
                    'Los datos de la actividad se actualizaron correctamente, '
                    .'pero no se pudo completar el cambio de portada.'
                );
        }

        return redirect()
            ->route('operador.actividades.index')
            ->with(
                'exito',
                __('operator.activity_updated', [
                    'name' => $actualizada['nombre'],
                ])
            );
    }

    public function destroy(
        Request $request,
        string $actividad
    ): RedirectResponse {
        $datos = $this->clienteCatalogo->obtener(
            $request,
            $actividad
        );

        $nombre = $datos['nombre'];

        $this->clienteCatalogo->eliminar(
            $request,
            $actividad
        );

        return redirect()
            ->route('operador.actividades.index')
            ->with(
                'exito',
                __('operator.activity_deleted', [
                    'name' => $nombre,
                ])
            );
    }

    public function toggleEstado(
        Request $request,
        string $actividad
    ): RedirectResponse {
        $actualizada = $this->clienteCatalogo->toggleEstado(
            $request,
            $actividad
        );

        return back()->with(
            'exito',
            __('operator.activity_status_changed', [
                'status' => $actualizada['estado'] === 'activo'
                    ? __('operator.active_status')
                    : __('operator.inactive_status'),
            ])
        );
    }

    private static function resolverPortadaCatalogo(
        mixed $portada
    ): ?string {
        if (! is_string($portada) || $portada === '') {
            return null;
        }

        $origen = rtrim((string) config('catalogo.url'), '/');

        if (str_starts_with($portada, '/storage/')) {
            return $origen.$portada;
        }

        if (! filter_var($portada, FILTER_VALIDATE_URL)) {
            return null;
        }

        $esHttps = parse_url($portada, PHP_URL_SCHEME) === 'https';

        $origenPortada = parse_url($portada, PHP_URL_SCHEME)
            .'://'.parse_url($portada, PHP_URL_HOST);

        $puertoPortada = parse_url($portada, PHP_URL_PORT);

        if ($puertoPortada !== null) {
            $origenPortada .= ':'.$puertoPortada;
        }

        $esMismoOrigen = $origenPortada === $origen;

        return ($esHttps || $esMismoOrigen) ? $portada : null;
    }
}
