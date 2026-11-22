<?php

namespace App\Modules\Itinerarios\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Itinerarios\Http\Requests\AceptarPropuestaRequest;
use App\Modules\Itinerarios\Http\Requests\GuardarItinerarioRequest;
use App\Modules\Itinerarios\Resources\ItinerarioResource;
use App\Modules\Itinerarios\Services\ConsultaItinerarios;
use App\Modules\Itinerarios\Services\EscrituraItinerarios;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class ItinerarioController extends Controller
{
    public function __construct(
        private readonly ConsultaItinerarios $consultas,
        private readonly EscrituraItinerarios $escrituras,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:5000'],
            'destino_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
        ]);

        return ItinerarioResource::collection($this->consultas->listar($this->identidad($request), $filtros));
    }

    public function store(GuardarItinerarioRequest $request): JsonResponse
    {
        $itinerario = $this->escrituras->crear($request->validated(), $this->identidad($request));

        return (new ItinerarioResource($this->consultas->detalle($itinerario)))->response()->setStatusCode(201);
    }

    public function aceptarPropuesta(AceptarPropuestaRequest $request): JsonResponse
    {
        $itinerario = $this->escrituras->aceptarPropuesta($request->validated(), $this->identidad($request));

        return (new ItinerarioResource($this->consultas->detalle($itinerario)))->response()
            ->setStatusCode($itinerario->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, string $id): ItinerarioResource
    {
        $itinerario = $this->consultas->propio($id, $this->identidad($request));

        return new ItinerarioResource($this->consultas->detalle($itinerario));
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->consultas->propio($id, $this->identidad($request))->delete();

        return response()->noContent();
    }

    public function agenda(Request $request): AnonymousResourceCollection
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:2147483647']]);
        $datos = $this->consultas->agenda($this->identidad($request));
        $itinerarios = $datos['itinerarios'];
        unset($datos['itinerarios']);

        return ItinerarioResource::collection($itinerarios)->additional($datos);
    }

    public function resumen(Request $request): JsonResponse
    {
        $datos = $this->consultas->resumen($this->identidad($request));
        $datos['itinerarios_recientes'] = ItinerarioResource::collection($datos['itinerarios_recientes'])->resolve($request);

        return response()->json(['data' => $datos]);
    }

    public function opciones(Request $request): AnonymousResourceCollection
    {
        $datos = $request->validate(['destino_id' => ['required', 'integer', 'min:1']]);

        return ItinerarioResource::collection($this->consultas->opciones($this->identidad($request), (string) $datos['destino_id']));
    }

    private function identidad(Request $request): IdentidadVerificada
    {
        return $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
    }
}
