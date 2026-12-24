<?php

namespace App\Modules\Establecimientos\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establecimientos\Http\Requests\FiltroEstablecimientoRequest;
use App\Modules\Establecimientos\Services\AdaptadorEstablecimientoCatalogo;
use App\Modules\Establecimientos\Services\ClienteCatalogoEstablecimientos;
use App\Modules\Establecimientos\Services\LecturaValoracionesEstablecimiento;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogoEstablecimientoController extends Controller
{
    public function __construct(
        private readonly ClienteCatalogoEstablecimientos $cliente,
        private readonly AdaptadorEstablecimientoCatalogo $adaptador,
        private readonly LecturaValoracionesEstablecimiento $valoraciones,
    ) {}

    public function index(FiltroEstablecimientoRequest $request): View
    {
        $filtros = $request->validated();
        $establecimientos = $this->adaptador->paginar($this->cliente->listarPublicos($filtros), route('catalogo.establecimientos.index'), $filtros);
        $this->valoraciones->resumir($establecimientos->getCollection());
        $opciones = $this->cliente->opciones();
        $destinos = collect($opciones['destinos'])->map(fn ($destino) => (object) $destino);
        $categorias = collect($opciones['categorias'])->map(fn ($categoria) => (object) $categoria);

        return view('catalogo.establecimientos.index', compact('establecimientos', 'destinos', 'categorias', 'filtros'));
    }

    public function show(Request $request, string $establecimiento): View
    {
        $establecimiento = $this->adaptador->convertir($this->cliente->obtenerPublico($establecimiento));
        $this->valoraciones->detalle($establecimiento, $request->user()?->id);

        return view('catalogo.establecimientos.show', compact('establecimiento'));
    }

    public function establecimientos(FiltroEstablecimientoRequest $request): View
    {
        return $this->index($request);
    }

    public function establecimientoDetalle(Request $request, string $establecimiento): View
    {
        return $this->show($request, $establecimiento);
    }
}
