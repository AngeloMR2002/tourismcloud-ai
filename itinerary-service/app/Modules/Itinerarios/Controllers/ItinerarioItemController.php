<?php

namespace App\Modules\Itinerarios\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Itinerarios\Http\Requests\GuardarItemRequest;
use App\Modules\Itinerarios\Resources\ItinerarioItemResource;
use App\Modules\Itinerarios\Services\ConsultaItinerarios;
use App\Modules\Itinerarios\Services\EscrituraItems;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

#[Group('Visitas del itinerario', 'Alta, edición y baja de visitas dentro de un itinerario propio.', weight: 2)]
class ItinerarioItemController extends Controller
{
    public function __construct(
        private readonly ConsultaItinerarios $consultas,
        private readonly EscrituraItems $escrituras,
    ) {}

    /**
     * Añadir una visita a un itinerario.
     */
    public function store(GuardarItemRequest $request, string $id): JsonResponse
    {
        $identidad = $this->identidad($request);
        $itinerario = $this->consultas->propio($id, $identidad);
        $item = $this->escrituras->guardar($itinerario, $request->validated(), $identidad);

        return (new ItinerarioItemResource($item))->response()->setStatusCode(201);
    }

    /**
     * Actualizar una visita.
     */
    public function update(GuardarItemRequest $request, string $id, string $itemId): ItinerarioItemResource
    {
        $identidad = $this->identidad($request);
        $itinerario = $this->consultas->propio($id, $identidad);
        $item = $this->escrituras->obtener($itemId, $itinerario);

        return new ItinerarioItemResource($this->escrituras->guardar($itinerario, $request->validated(), $identidad, $item));
    }

    /**
     * Eliminar una visita.
     */
    public function destroy(Request $request, string $id, string $itemId): Response
    {
        $itinerario = $this->consultas->propio($id, $this->identidad($request));
        $this->escrituras->eliminar($itinerario, $itemId);

        return response()->noContent();
    }

    private function identidad(Request $request): IdentidadVerificada
    {
        return $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
    }
}
