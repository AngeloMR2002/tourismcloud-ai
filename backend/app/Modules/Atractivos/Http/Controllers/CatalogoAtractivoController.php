<?php

namespace App\Modules\Atractivos\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Atractivos\Http\Requests\FiltroAtractivoRequest;
use App\Modules\Atractivos\Services\AdaptadorAtractivoCatalogo;
use App\Modules\Atractivos\Services\ClienteCatalogoAtractivos;
use App\Modules\Atractivos\Services\LecturaValoracionesAtractivo;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogoAtractivoController extends Controller
{
    public function __construct(
        private readonly ClienteCatalogoAtractivos $cliente,
        private readonly AdaptadorAtractivoCatalogo $adaptador,
        private readonly LecturaValoracionesAtractivo $valoraciones,
    ) {}

    public function index(FiltroAtractivoRequest $request): View
    {
        $filtros = $request->validated();
        $atractivos = $this->adaptador->paginar($this->cliente->listarPublicos($filtros), route('catalogo.atractivos.index'), $filtros);
        $this->valoraciones->resumir($atractivos->getCollection());
        $opciones = $this->cliente->opciones();
        $destinos = collect($opciones['destinos'])->map(fn ($destino) => (object) $destino);
        $categorias = collect($opciones['categorias'])->map(fn ($categoria) => (object) $categoria);

        return view('catalogo.atractivos.index', compact('atractivos', 'destinos', 'categorias', 'filtros'));
    }

    public function show(Request $request, string $atractivo): View
    {
        $atractivo = $this->adaptador->convertir($this->cliente->obtenerPublico($atractivo));
        $this->valoraciones->detalle($atractivo, $request->user()?->id);

        return view('catalogo.atractivos.show', compact('atractivo'));
    }

    public function atractivos(FiltroAtractivoRequest $request): View
    {
        return $this->index($request);
    }

    public function atractivoDetalle(Request $request, string $atractivo): View
    {
        return $this->show($request, $atractivo);
    }
}
