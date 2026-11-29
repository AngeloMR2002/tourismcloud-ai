<?php

namespace App\Modules\Rutas\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Rutas\Http\Requests\FiltroRutaPublicoRequest;
use App\Modules\Rutas\Resources\RutaResource;
use App\Modules\Rutas\Services\ConsultaRutas;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Rutas', 'Consulta pública de rutas y sus paradas.', weight: 5)]
class RutaController extends Controller
{
    public function __construct(private readonly ConsultaRutas $consultas) {}

    /**
     * Listar rutas.
     */
    public function index(FiltroRutaPublicoRequest $request): JsonResponse
    {
        $rutas = $this->consultas->listarPublicas($request->validated());
        $rutas->through(fn ($ruta) => (new RutaResource($ruta))->resolve($request));

        return response()->json(['data' => $rutas]);
    }

    /**
     * Consultar una ruta con sus paradas.
     */
    public function show(string $id): RutaResource
    {
        return new RutaResource($this->consultas->obtenerPublica($id));
    }

    /**
     * Listar opciones de filtro.
     */
    public function opciones(): JsonResponse
    {
        return response()->json(['data' => $this->consultas->opcionesPublicas()]);
    }
}
