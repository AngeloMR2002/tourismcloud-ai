<?php

namespace App\Modules\Itinerarios\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Itinerarios\Http\Requests\CalendarioItinerariosRequest;
use App\Modules\Itinerarios\Http\Requests\CancelarItinerarioRequest;
use App\Modules\Itinerarios\Resources\ItinerarioResource;
use App\Modules\Itinerarios\Services\ConsultaItinerarios;
use App\Modules\Itinerarios\Services\EnviosItinerarios;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * Viajes que los turistas enviaron a la empresa. El administrador ve todos los de su empresa; el operador, solo
 * los de sus destinos asignados. Un viaje fuera de ese alcance responde 404, igual que uno inexistente.
 */
#[Group('Calendario de la empresa', 'Viajes enviados por los turistas a la empresa de su destino.', weight: 2)]
class ItinerarioEmpresaController extends Controller
{
    public function __construct(
        private readonly EnviosItinerarios $envios,
        private readonly ConsultaItinerarios $consultas,
    ) {}

    /**
     * Calendario de viajes enviados a la empresa.
     *
     * Devuelve los viajes que se cruzan con el rango (máximo 42 días). Con `con_visitas=1` (máximo 7 días)
     * incluye los días con sus visitas, para la vista de semana. Se limita a 500 viajes por consulta.
     */
    public function calendario(CalendarioItinerariosRequest $request): AnonymousResourceCollection
    {
        $datos = $request->validated();
        $resultado = $this->envios->calendario($datos['desde'], $datos['hasta'], $request->boolean('con_visitas'), $this->identidad($request));

        return ItinerarioResource::collection($resultado['itinerarios'])->additional([
            'meta' => ['desde' => $datos['desde'], 'hasta' => $datos['hasta'], 'limite_alcanzado' => $resultado['limite_alcanzado']],
        ]);
    }

    /**
     * Consultar un viaje enviado a la empresa, con sus días y visitas.
     */
    public function show(Request $request, string $id): ItinerarioResource
    {
        return new ItinerarioResource($this->envios->detalle($id, $this->identidad($request)));
    }

    /**
     * Marcar un viaje como atendido por la empresa.
     *
     * Registra quién y cuándo; repetirlo no cambia el primer registro. Solo para viajes confirmados.
     *
     * @throws ValidationException
     */
    public function atender(Request $request, string $id): ItinerarioResource
    {
        return new ItinerarioResource($this->consultas->detalle($this->envios->atender($id, $this->identidad($request))));
    }

    /**
     * Cancelar un viaje confirmado, con un motivo que verá el turista.
     */
    public function cancelar(CancelarItinerarioRequest $request, string $id): ItinerarioResource
    {
        $itinerario = $this->envios->cancelar($id, $request->validated('motivo'), $this->identidad($request));

        return new ItinerarioResource($this->consultas->detalle($itinerario));
    }

    private function identidad(Request $request): IdentidadVerificada
    {
        return $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
    }
}
