<?php

namespace App\Modules\Rutas\Services;

use App\Modules\Rutas\Http\Requests\RutaRequest;

class EnvioRutaCatalogo
{
    public function __construct(private readonly ClienteCatalogoRutas $cliente) {}

    public function preparar(RutaRequest $request): array
    {
        $datos = $request->safe()->except(['imagen_portada']);
        if ($request->isMethod('post')) {
            unset($datos['quitar_portada']);
        }
        foreach (['distancia_km'] as $campo) {
            if (isset($datos[$campo])) {
                $datos[$campo] = (string) $datos[$campo];
            }
        }
        if ($request->hasFile('imagen_portada')) {
            $datos['portada_carga'] = $this->cliente->cargar($request, $request->file('imagen_portada'), 'portada');
        }

        return $datos;
    }
}
