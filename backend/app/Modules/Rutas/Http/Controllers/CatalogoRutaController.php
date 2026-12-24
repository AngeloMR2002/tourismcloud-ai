<?php

namespace App\Modules\Rutas\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Rutas\Http\Requests\FiltroRutaPublicoRequest;
use App\Modules\Rutas\Services\AdaptadorRutaCatalogo;
use App\Modules\Rutas\Services\ClienteCatalogoRutas;
use Illuminate\View\View;

class CatalogoRutaController extends Controller
{
    public function __construct(private readonly ClienteCatalogoRutas $cliente, private readonly AdaptadorRutaCatalogo $adaptador) {}

    public function index(FiltroRutaPublicoRequest $request): View
    {
        $filtros = $request->validated();
        $rutas = $this->adaptador->paginar($this->cliente->listarPublicos($filtros), route('catalogo.rutas.index'), $filtros);
        $destinos = collect($this->cliente->opciones()['destinos'])->map(fn ($destino) => (object) $destino);

        return view('rutas::catalogo.index', compact('rutas', 'destinos', 'filtros'));
    }

    public function show(string $ruta): View
    {
        $ruta = $this->adaptador->convertir($this->cliente->obtenerPublico($ruta));

        return view('rutas::catalogo.show', compact('ruta'));
    }
}
