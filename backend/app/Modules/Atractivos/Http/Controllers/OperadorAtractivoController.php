<?php

namespace App\Modules\Atractivos\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Atractivos\Http\Requests\AtractivoRequest;
use App\Modules\Atractivos\Services\AdaptadorAtractivoCatalogo;
use App\Modules\Atractivos\Services\ClienteCatalogoAtractivos;
use App\Modules\Atractivos\Services\EnvioAtractivoCatalogo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class OperadorAtractivoController extends Controller
{
    public function __construct(
        private readonly ClienteCatalogoAtractivos $cliente,
        private readonly AdaptadorAtractivoCatalogo $adaptador,
        private readonly EnvioAtractivoCatalogo $envio,
    ) {}

    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'destino_id' => ['nullable', 'integer', 'min:1'],
            'busqueda' => ['nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $atractivos = $this->adaptador->paginar($this->cliente->listar($request, $filtros), route('operador.atractivos.index'), $filtros, true);
        $opciones = $this->cliente->opciones($request);
        $destinos = collect($opciones['destinos'])->map(fn ($destino) => (object) $destino);

        return view('operador.atractivos.index', compact('atractivos', 'destinos'));
    }

    public function create(Request $request): View
    {
        $opciones = $this->cliente->opciones($request);
        $destinos = collect($opciones['destinos'])->map(fn ($destino) => (object) $destino);
        $categorias = collect($opciones['categorias'])->map(fn ($categoria) => (object) $categoria);

        return view('operador.atractivos.create', compact('destinos', 'categorias'));
    }

    public function store(AtractivoRequest $request): RedirectResponse
    {
        try {
            $datos = $this->cliente->crear($request, $this->envio->preparar($request));
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return redirect()->route('operador.atractivos.index')
            ->with('exito', __('operator_attractions.attraction_created', ['name' => $datos['nombre']]));
    }

    public function edit(Request $request, string $atractivo): View
    {
        $atractivo = $this->adaptador->convertir($this->cliente->obtener($request, $atractivo));
        $opciones = $this->cliente->opciones($request);
        $destinos = collect($opciones['destinos'])->map(fn ($destino) => (object) $destino);
        $categorias = collect($opciones['categorias'])->map(fn ($categoria) => (object) $categoria);

        return view('operador.atractivos.edit', compact('atractivo', 'destinos', 'categorias'));
    }

    public function update(AtractivoRequest $request, string $atractivo): RedirectResponse
    {
        try {
            $datos = $this->cliente->actualizar($request, $atractivo, $this->envio->preparar($request));
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return redirect()->route('operador.atractivos.index')
            ->with('exito', __('operator_attractions.attraction_updated', ['name' => $datos['nombre']]));
    }

    public function destroy(Request $request, string $atractivo): RedirectResponse
    {
        try {
            $datos = $this->cliente->obtener($request, $atractivo);
            $this->cliente->eliminar($request, $atractivo);
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return redirect()->route('operador.atractivos.index')
            ->with('exito', __('operator_attractions.attraction_deleted', ['name' => $datos['nombre']]));
    }

    public function toggleEstado(Request $request, string $atractivo): RedirectResponse
    {
        $datos = $request->validate(['estado' => ['required', 'in:activo,inactivo']]);
        try {
            $this->cliente->establecerEstado($request, $atractivo, $datos['estado']);
        } catch (HttpException $exception) {
            return $this->fallo($request, $exception);
        }

        return back()->with('exito', __('operator_attractions.status_changed', ['status' => __('operator_attractions.'.$datos['estado'])]));
    }

    public function eliminarImagen(Request $request, string $atractivo, string $imagen): JsonResponse
    {
        $this->cliente->eliminarImagen($request, $atractivo, $imagen);

        return response()->json(['exito' => true, 'mensaje' => __('operator_attractions.image_deleted')]);
    }

    private function fallo(Request $request, HttpException $exception): RedirectResponse
    {
        if (! in_array($exception->getStatusCode(), [502, 503], true)) {
            throw $exception;
        }

        return back()->withInput($request->except('_token', '_method', 'imagen_portada', 'galeria'))
            ->withErrors(['catalogo' => __('operator_attractions.catalog_unavailable')]);
    }
}
