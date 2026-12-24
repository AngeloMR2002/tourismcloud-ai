<?php

namespace App\Modules\Itinerarios\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Itinerarios\Http\Requests\AceptarPropuestaRequest;
use App\Modules\Itinerarios\Http\Requests\EnviarItinerarioRequest;
use App\Modules\Itinerarios\Http\Requests\GuardarItinerarioRequest;
use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Itinerarios\Resources\ItinerarioResource;
use App\Modules\Itinerarios\Services\ConsultaItinerarios;
use App\Modules\Itinerarios\Services\EnviosItinerarios;
use App\Modules\Itinerarios\Services\EscrituraItinerarios;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

#[Group('Itinerarios', 'Itinerarios del turista, agenda, resúmenes y aceptación de propuestas de IA.', weight: 1)]
class ItinerarioController extends Controller
{
    public function __construct(
        private readonly ConsultaItinerarios $consultas,
        private readonly EscrituraItinerarios $escrituras,
        private readonly EnviosItinerarios $envios,
    ) {}

    /**
     * Listar los itinerarios del turista.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:5000'],
            'destino_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
        ]);

        return ItinerarioResource::collection($this->consultas->listar($this->identidad($request), $filtros));
    }

    /**
     * Crear un itinerario.
     *
     * Compone las visitas por día con una regla determinista a partir de la preferencia del turista y del catálogo.
     */
    public function store(GuardarItinerarioRequest $request): JsonResponse
    {
        $itinerario = $this->escrituras->crear($request->validated(), $this->identidad($request));

        return (new ItinerarioResource($this->consultas->detalle($itinerario)))->response()->setStatusCode(201);
    }

    /**
     * Guardar una propuesta de IA aceptada.
     *
     * Valida la propuesta completa contra el catálogo. Es idempotente por `propuesta_id`: un reintento devuelve el mismo itinerario.
     */
    public function aceptarPropuesta(AceptarPropuestaRequest $request): JsonResponse
    {
        $itinerario = $this->escrituras->aceptarPropuesta($request->validated(), $this->identidad($request));

        return (new ItinerarioResource($this->consultas->detalle($itinerario)))->response()
            ->setStatusCode($itinerario->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Consultar un itinerario propio con sus días y visitas.
     */
    public function show(Request $request, string $id): ItinerarioResource
    {
        $itinerario = $this->consultas->propio($id, $this->identidad($request));

        return new ItinerarioResource($this->consultas->detalle($itinerario));
    }

    /**
     * Eliminar un itinerario propio.
     *
     * Un itinerario enviado a la agencia no se elimina: primero hay que retirar el envío.
     *
     * @throws ValidationException
     */
    public function destroy(Request $request, string $id): Response
    {
        $itinerario = $this->consultas->propio($id, $this->identidad($request));
        if ($itinerario->estado === Itinerario::CONFIRMADO) {
            throw ValidationException::withMessages(['itinerario' => 'Retira el envío a la agencia antes de eliminar el itinerario.']);
        }
        $itinerario->delete();

        return response()->noContent();
    }

    /**
     * Enviar un itinerario propio a la agencia de su destino.
     *
     * Pasa a «confirmado»: aparece en el calendario de la empresa y no se puede editar hasta retirar el envío.
     * Requiere fecha de inicio (hoy o más adelante, hora de Perú), al menos una visita y el destino activo.
     * Repetir el envío de un itinerario ya confirmado no lo cambia.
     */
    public function enviar(EnviarItinerarioRequest $request, string $id): ItinerarioResource
    {
        $itinerario = $this->envios->enviar($id, $request->telefono(), $this->identidad($request));

        return new ItinerarioResource($this->consultas->detalle($itinerario));
    }

    /**
     * Retirar el envío a la agencia.
     *
     * Solo antes de la fecha de inicio y mientras la agencia no lo haya atendido. El itinerario vuelve a
     * «guardado» y se puede editar otra vez.
     *
     * @throws ValidationException
     */
    public function retirar(Request $request, string $id): ItinerarioResource
    {
        $itinerario = $this->envios->retirar($id, $this->identidad($request));

        return new ItinerarioResource($this->consultas->detalle($itinerario));
    }

    /**
     * Consultar la agenda de visitas programadas.
     */
    public function agenda(Request $request): AnonymousResourceCollection
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:2147483647']]);
        $datos = $this->consultas->agenda($this->identidad($request));
        $itinerarios = $datos['itinerarios'];
        unset($datos['itinerarios']);

        return ItinerarioResource::collection($itinerarios)->additional($datos);
    }

    /**
     * Consultar el resumen de itinerarios (del turista o global, según la ruta).
     */
    public function resumen(Request $request): JsonResponse
    {
        $datos = $this->consultas->resumen($this->identidad($request));
        $datos['itinerarios_recientes'] = ItinerarioResource::collection($datos['itinerarios_recientes'])->resolve($request);

        return response()->json(['data' => $datos]);
    }

    /**
     * Listar opciones para formularios de itinerario.
     */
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
