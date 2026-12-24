<?php

namespace App\Modules\Establecimientos\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establecimientos\Http\Requests\EstablecimientoRequest;
use App\Modules\Establecimientos\Services\AdaptadorEstablecimientoCatalogo;
use App\Modules\Establecimientos\Services\ClienteCatalogoEstablecimientos;
use App\Modules\Establecimientos\Services\EnvioEstablecimientoCatalogo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ProveedorEstablecimientoController extends Controller
{
    public function __construct(
        private readonly ClienteCatalogoEstablecimientos $cliente,
        private readonly AdaptadorEstablecimientoCatalogo $adaptador,
        private readonly EnvioEstablecimientoCatalogo $envio,
    ) {}

    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'destino_id' => ['nullable', 'integer', 'min:1'],
            'busqueda' => ['nullable', 'string', 'max:100'],
            'tipo' => ['nullable', 'in:hotel,restaurante,transporte,agencia,otro'],
            'rango_precio' => ['nullable', 'in:Bajo,Medio,Alto,Lujoso'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $establecimientos = $this->adaptador->paginar($this->cliente->listar($request, $filtros), route('proveedor.establecimientos.index'), $filtros, true);
        $opciones = $this->cliente->opciones($request);
        $destinos = collect($opciones['destinos'])->map(fn ($destino) => (object) $destino);

        return view('proveedor.establecimientos.index', compact('establecimientos', 'destinos'));
    }

    public function create(Request $request): View
    {
        $opciones = $this->cliente->opciones($request);
        $destinos = collect($opciones['destinos'])->map(fn ($destino) => (object) $destino);
        $categorias = collect($opciones['categorias'])->map(fn ($categoria) => (object) $categoria);

        return view('proveedor.establecimientos.create', compact('destinos', 'categorias'));
    }

    public function store(EstablecimientoRequest $request): RedirectResponse
    {
        try {
            $datos = $this->cliente->crear($request, $this->envio->preparar($request));
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return redirect()->route('proveedor.establecimientos.index')
            ->with('exito', __('provider_places.created', ['name' => $datos['nombre']]));
    }

    public function edit(Request $request, string $establecimiento): View
    {
        $establecimiento = $this->adaptador->convertir($this->cliente->obtener($request, $establecimiento));
        $opciones = $this->cliente->opciones($request);
        $destinos = collect($opciones['destinos'])->map(fn ($destino) => (object) $destino);
        $categorias = collect($opciones['categorias'])->map(fn ($categoria) => (object) $categoria);

        return view('proveedor.establecimientos.edit', compact('establecimiento', 'destinos', 'categorias'));
    }

    public function update(EstablecimientoRequest $request, string $establecimiento): RedirectResponse
    {
        try {
            $datos = $this->cliente->actualizar($request, $establecimiento, $this->envio->preparar($request));
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return redirect()->route('proveedor.establecimientos.index')
            ->with('exito', __('provider_places.updated', ['name' => $datos['nombre']]));
    }

    public function destroy(Request $request, string $establecimiento): RedirectResponse
    {
        try {
            $datos = $this->cliente->obtener($request, $establecimiento);
            $this->cliente->eliminar($request, $establecimiento);
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return redirect()->route('proveedor.establecimientos.index')
            ->with('exito', __('provider_places.deleted', ['name' => $datos['nombre']]));
    }

    public function toggleEstado(Request $request, string $establecimiento): RedirectResponse
    {
        $datos = $request->validate(['estado' => ['required', 'in:activo,inactivo']]);
        try {
            $this->cliente->establecerEstado($request, $establecimiento, $datos['estado']);
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return back()->with('exito', __('provider_places.status_changed', ['status' => __('provider_places.'.($datos['estado'] === 'activo' ? 'active' : 'inactive'))]));
    }

    public function eliminarImagen(Request $request, string $establecimiento, string $imagen): JsonResponse
    {
        $this->cliente->eliminarImagen($request, $establecimiento, $imagen);

        return response()->json(['exito' => true, 'mensaje' => __('provider_places.image_deleted')]);
    }

    private function fallo(Request $request, HttpException $exception): RedirectResponse
    {
        if (! in_array($exception->getStatusCode(), [502, 503], true)) {
            throw $exception;
        }

        return back()->withInput($request->except('_token', '_method', 'imagen_portada', 'galeria'))
            ->withErrors(['catalogo' => __('provider_places.catalog_unavailable')]);
    }
}
