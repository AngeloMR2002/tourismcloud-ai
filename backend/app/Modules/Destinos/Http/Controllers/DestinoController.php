<?php

namespace App\Modules\Destinos\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Destinos\Http\Requests\DestinoRequest;
use App\Modules\Destinos\Services\AdaptadorDestinoCatalogo;
use App\Modules\Destinos\Services\ClienteCatalogoDestinos;
use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DestinoController extends Controller
{
    public function __construct(
        private readonly ClienteCatalogoDestinos $cliente,
        private readonly AdaptadorDestinoCatalogo $adaptador,
    ) {}

    public function index(Request $request): View
    {
        $filtros = $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $destinos = $this->adaptador->paginar(
            $this->cliente->listar($request, (int) ($filtros['page'] ?? 1)),
            route('admin.destinos.index'),
        );
        $operadores = Usuario::query()->whereIn('id', $destinos->getCollection()->pluck('operador_id')->filter()->unique())
            ->get(['id', 'nombre', 'apellido'])->keyBy('id');
        foreach ($destinos as $destino) {
            $destino->operador = $operadores->get($destino->operador_id);
        }

        return view('destinos.index', compact('destinos'));
    }

    public function create(): View
    {
        // Traemos solo a los usuarios que son operadores turísticos para asignarlos
        $operadores = Usuario::where('rol', 'operador_turistico')->where('estado', 'activo')->get();

        return view('destinos.create', compact('operadores'));
    }

    public function store(DestinoRequest $request): RedirectResponse
    {
        try {
            $this->cliente->crear($request, $request->validated());
        } catch (HttpException $exception) {
            return $this->falloDeEscritura($request, $exception);
        }

        return redirect()->route('admin.destinos.index')->with('exito', __('admin_destinations.created'));
    }

    public function edit(Request $request, string $destino): View
    {
        $destino = $this->adaptador->convertir($this->cliente->obtener($request, $destino));
        $operadores = Usuario::where('rol', 'operador_turistico')->where('estado', 'activo')->get();

        return view('destinos.edit', compact('destino', 'operadores'));
    }

    public function update(DestinoRequest $request, string $destino): RedirectResponse
    {
        try {
            $this->cliente->actualizar($request, $destino, $request->validated());
        } catch (HttpException $exception) {
            return $this->falloDeEscritura($request, $exception);
        }

        return redirect()->route('admin.destinos.index')->with('exito', __('admin_destinations.updated'));
    }

    public function toggleEstado(Request $request, string $destino): RedirectResponse
    {
        $datos = $request->validate(['estado' => ['required', 'in:activo,inactivo']]);
        try {
            $this->cliente->establecerEstado($request, $destino, $datos['estado']);
        } catch (HttpException $exception) {
            return $this->falloDeEscritura($request, $exception);
        }

        return back()->with('exito', __('admin_destinations.status_updated'));
    }

    private function falloDeEscritura(Request $request, HttpException $exception): RedirectResponse
    {
        if (! in_array($exception->getStatusCode(), [502, 503], true)) {
            throw $exception;
        }

        return back()->withInput($request->except('_token', '_method'))
            ->withErrors(['catalogo' => __('admin_destinations.catalog_unavailable')]);
    }
}
