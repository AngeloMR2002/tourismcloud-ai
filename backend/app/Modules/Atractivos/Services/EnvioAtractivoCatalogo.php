<?php

namespace App\Modules\Atractivos\Services;

use App\Modules\Atractivos\Http\Requests\AtractivoRequest;

class EnvioAtractivoCatalogo
{
    public function __construct(private readonly ClienteCatalogoAtractivos $cliente) {}

    public function preparar(AtractivoRequest $request): array
    {
        $datos = $request->safe()->except(['imagen_portada', 'galeria']);
        $datos['horarios'] = (object) ($datos['horarios'] ?? []);
        if ($request->hasFile('imagen_portada')) {
            $datos['portada_carga'] = $this->cliente->cargar($request, $request->file('imagen_portada'), 'portada');
        }
        $cargas = [];
        foreach ($request->file('galeria', []) as $archivo) {
            $cargas[] = $this->cliente->cargar($request, $archivo, 'galeria');
        }
        if ($cargas !== []) {
            $datos['galeria_cargas'] = $cargas;
        }

        return $datos;
    }
}
