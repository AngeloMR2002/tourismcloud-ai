<?php

namespace App\Modules\Rutas\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Rutas\Http\Requests\FiltroRutaOperadorRequest;
use App\Modules\Rutas\Http\Requests\RutaRequest;
use App\Modules\Rutas\Services\AdaptadorRutaCatalogo;
use App\Modules\Rutas\Services\ClienteCatalogoRutas;
use App\Modules\Rutas\Services\EnvioRutaCatalogo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class OperadorRutaController extends Controller
{
    public function __construct(
        private readonly ClienteCatalogoRutas $cliente,
        private readonly AdaptadorRutaCatalogo $adaptador,
        private readonly EnvioRutaCatalogo $envio,
    ) {}

    public function index(FiltroRutaOperadorRequest $request): View
    {
        $filtros = $request->validated();
        $rutas = $this->adaptador->paginar($this->cliente->listar($request, $filtros), route('operador.rutas.index'), $filtros, true);
        $opciones = $this->cliente->opciones($request, listado: true);
        $destinos = collect($opciones['destinos'])->map(fn ($destino) => (object) $destino);

        return view('rutas::operador.index', compact('rutas', 'destinos', 'filtros'));
    }

    public function create(Request $request): View
    {
        $opciones = $this->cliente->opciones($request);
        $destinos = collect($opciones['destinos'])->map(fn ($destino) => (object) $destino);
        $destinoSeleccionado = $request->query('destino_id');
        if (! $destinos->contains('id', $destinoSeleccionado)) {
            $destinoSeleccionado = null;
        }
        $atractivosPorDestino = $opciones['atractivos_por_destino'];

        return view('rutas::operador.create', compact('destinos', 'destinoSeleccionado', 'atractivosPorDestino'));
    }

    public function store(RutaRequest $request): RedirectResponse
    {
        try {
            $datos = $this->cliente->crear($request, $this->envio->preparar($request));
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return redirect()->route('operador.rutas.index')
            ->with('exito', __('operator_routes.route_created', ['name' => $datos['nombre']]));
    }

    public function edit(Request $request, string $ruta): View
    {
        $id = $ruta;
        $ruta = $this->adaptador->convertir($this->cliente->obtener($request, $id));
        $opciones = $this->cliente->opciones($request, $id);
        $destinos = collect($opciones['destinos'])->map(fn ($destino) => (object) $destino);
        $atractivosPorDestino = $opciones['atractivos_por_destino'];

        return view('rutas::operador.edit', compact('ruta', 'destinos', 'atractivosPorDestino'));
    }

    public function update(RutaRequest $request, string $ruta): RedirectResponse
    {
        try {
            $datos = $this->cliente->actualizar($request, $ruta, $this->envio->preparar($request));
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return redirect()->route('operador.rutas.index')
            ->with('exito', __('operator_routes.route_updated', ['name' => $datos['nombre']]));
    }

    public function destroy(Request $request, string $ruta): RedirectResponse
    {
        try {
            $datos = $this->cliente->obtener($request, $ruta);
            $this->cliente->eliminar($request, $ruta);
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return redirect()->route('operador.rutas.index')
            ->with('exito', __('operator_routes.route_deleted', ['name' => $datos['nombre']]));
    }

    public function toggleEstado(Request $request, string $ruta): RedirectResponse
    {
        $datos = $request->validate(['estado' => ['required', 'in:activo,inactivo']]);
        try {
            $this->cliente->establecerEstado($request, $ruta, $datos['estado']);
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return back()->with('exito', __('operator_routes.route_status_changed', ['status' => __('operator_routes.'.($datos['estado'] === 'activo' ? 'active' : 'inactive_status'))]));
    }

    private function fallo(Request $request, HttpException $exception): RedirectResponse
    {
        if (! in_array($exception->getStatusCode(), [502, 503], true)) {
            throw $exception;
        }

        return back()->withInput($request->except('_token', '_method', 'imagen_portada'))
            ->withErrors(['catalogo' => __('operator_routes.catalog_unavailable')]);
    }
}
