<?php

namespace App\Modules\Rutas\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\ExtractorJsonAdministrativo;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Rutas\Http\Requests\FiltroRutaOperadorRequest;
use App\Modules\Rutas\Resources\RutaResource;
use App\Modules\Rutas\Services\CargasRuta;
use App\Modules\Rutas\Services\ConsultaRutas;
use App\Modules\Rutas\Services\EscrituraRutas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class OperadorRutaController extends Controller
{
    public function __construct(
        private readonly ConsultaRutas $consultas,
        private readonly EscrituraRutas $escrituras,
        private readonly CargasRuta $cargas,
        private readonly ExtractorJsonAdministrativo $extractor,
    ) {}

    public function index(FiltroRutaOperadorRequest $request): AnonymousResourceCollection
    {
        return RutaResource::collection($this->consultas->listarDelOperador($this->identidad($request), $request->validated()));
    }

    public function show(Request $request, string $id): RutaResource
    {
        return new RutaResource($this->consultas->obtenerDelOperador($this->identidad($request), $id));
    }

    public function opciones(Request $request, ?string $id = null): JsonResponse
    {
        $datos = $request->validate(['contexto' => ['sometimes', 'in:listado']]);

        return response()->json(['data' => $this->consultas->opcionesDelOperador($this->identidad($request), $id, ($datos['contexto'] ?? null) === 'listado')]);
    }

    public function store(Request $request): JsonResponse
    {
        $ruta = $this->escrituras->crear($this->identidad($request), $this->extractor->extraer($request));

        return (new RutaResource($ruta))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): RutaResource
    {
        return new RutaResource($this->escrituras->actualizar($this->identidad($request), $id, $this->extractor->extraer($request)));
    }

    public function estado(Request $request, string $id): RutaResource
    {
        return new RutaResource($this->escrituras->estado($this->identidad($request), $id, $this->extractor->extraer($request)));
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->escrituras->eliminar($this->identidad($request), $id);

        return response()->noContent();
    }

    public function cargar(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->cargas->recibir($this->identidad($request), $request, 'portada')], 201);
    }

    private function identidad(Request $request): IdentidadVerificada
    {
        $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
        abort_unless($identidad instanceof IdentidadVerificada, 401);

        return $identidad;
    }
}
