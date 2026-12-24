<?php

namespace App\Modules\Destinos\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Destinos\Http\Requests\DestinoRequest;
use App\Modules\Destinos\Services\AdaptadorDestinoCatalogo;
use App\Modules\Destinos\Services\ClienteCatalogoDestinos;
use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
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

    public function create(Request $request): View
    {
        $operadores = $this->operadoresDeLaEmpresa($request);

        return view('destinos.create', compact('operadores'));
    }

    public function store(DestinoRequest $request): RedirectResponse
    {
        try {
            $this->cliente->crear($request, $this->datosParaCatalogo($request));
        } catch (HttpException $exception) {
            return $this->falloDeEscritura($request, $exception);
        }

        return redirect()->route('admin.destinos.index')->with('exito', __('admin_destinations.created'));
    }

    public function edit(Request $request, string $destino): View
    {
        $destino = $this->adaptador->convertir($this->cliente->obtener($request, $destino));
        $operadores = $this->operadoresDeLaEmpresa($request);

        return view('destinos.edit', compact('destino', 'operadores'));
    }

    public function update(DestinoRequest $request, string $destino): RedirectResponse
    {
        try {
            $this->cliente->actualizar($request, $destino, $this->datosParaCatalogo($request));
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

    /**
     * Operadores activos de la empresa del administrador: los únicos que pueden encargarse de sus destinos.
     *
     * @return Collection<int, Usuario>
     */
    private function operadoresDeLaEmpresa(Request $request): Collection
    {
        return Usuario::query()
            ->where('rol', 'operador_turistico')
            ->where('estado', 'activo')
            ->where('organizacion_id', $request->user()->organizacion_id)
            ->get();
    }

    /** La imagen viaja aparte como carga temporal; el destino solo recibe su identificador. */
    private function datosParaCatalogo(DestinoRequest $request): array
    {
        $datos = $request->safe()->except(['imagen_portada', 'quitar_portada']);
        if ($request->hasFile('imagen_portada')) {
            $datos['portada_carga'] = $this->cliente->cargarPortada($request, $request->file('imagen_portada'));
        } elseif ($request->isMethod('put') && $request->validated('quitar_portada')) {
            $datos['quitar_portada'] = true;
        }

        return $datos;
    }

    private function falloDeEscritura(Request $request, HttpException $exception): RedirectResponse
    {
        if (! in_array($exception->getStatusCode(), [502, 503], true)) {
            throw $exception;
        }

        return back()->withInput($request->except('_token', '_method', 'imagen_portada'))
            ->withErrors(['catalogo' => __('admin_destinations.catalog_unavailable')]);
    }
}
