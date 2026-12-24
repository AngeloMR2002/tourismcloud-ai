<?php

namespace App\Modules\GeneracionItinerarios\Http\Controllers;

use App\Modules\GeneracionItinerarios\Http\Requests\GenerarItinerarioRequest;
use App\Modules\GeneracionItinerarios\Services\ContextoTuristicoService;
use App\Modules\GeneracionItinerarios\Services\GeneracionItinerarioService;
use App\Modules\GeneracionItinerarios\Services\InterpretadorIndicaciones;
use App\Modules\SolicitudesIA\Services\SolicitudIAService;
use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group('Generación de itinerarios', 'Propuestas de itinerario con IA que respetan fechas, presupuesto, intereses y horarios.', weight: 1)]
final class GeneracionItinerarioController
{
    /**
     * Generar una propuesta de itinerario.
     *
     * Si hay indicaciones en texto libre, el proveedor LLM las interpreta; luego el optimizador compone las
     * visitas con los atractivos, actividades y rutas activos del destino, y el validador comprueba presupuesto,
     * horarios de apertura, jornada y separación entre visitas. La solicitud se registra en Firestore con sus
     * estados (`pendiente` → `procesando` → `completada` / `fallida`).
     *
     * `presupuesto_maximo` y `jornada_preferida` no se aceptan en el cuerpo: se toman de las preferencias
     * guardadas del turista, que `backend` envía en `contexto`. Sin proveedor LLM configurado, una petición con
     * indicaciones responde 503; sin indicaciones, la generación es determinista.
     */
    #[BodyParameter('destino_id', 'Destino del catálogo. Puede omitirse si las indicaciones nombran uno.', type: 'int', example: 1)]
    #[BodyParameter('fecha_inicio', 'Primer día del viaje (AAAA-MM-DD).', type: 'string', format: 'date', example: '2026-12-10')]
    #[BodyParameter('fecha_fin', 'Último día del viaje (AAAA-MM-DD); como máximo 60 días después del inicio.', type: 'string', format: 'date', example: '2026-12-11')]
    #[BodyParameter('categorias_interes', 'IDs de categorías de interés del catálogo, sin repetir.', required: false, type: 'list<int>', example: [1, 2])]
    #[BodyParameter('indicaciones', 'Indicaciones en texto libre (hasta 2000 caracteres). Requieren un proveedor LLM.', required: false, type: 'string', example: 'Prefiero museos por la tarde y poca caminata.')]
    #[BodyParameter('contexto', 'Preferencias guardadas y reglas de composición del turista, obtenidas de itinerary-service. Lo añade backend; nunca procede del navegador.', type: 'object', example: [
        'preferencias' => ['turista_id' => '4', 'presupuesto_max' => '450.00', 'hora_inicio_preferida' => '09:00', 'hora_fin_preferida' => '18:00'],
        'reglas_composicion' => ['jornada_predeterminada' => ['inicio' => '09:00', 'fin' => '18:00'], 'duracion_predeterminada_min' => 90, 'separacion_visitas_min' => 30],
    ])]
    public function generar(GenerarItinerarioRequest $request, GeneracionItinerarioService $servicio, InterpretadorIndicaciones $interprete): JsonResponse
    {
        return response()->json($servicio->generar($request->validated(), $request, $interprete), 201)
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Consultar una propuesta generada.
     *
     * Devuelve el resultado de una solicitud completada del propio turista y de su organización. Una propuesta
     * ajena, de otra organización o no completada responde 404, sin confirmar que exista.
     */
    public function mostrar(string $id, Request $request, ContextoTuristicoService $contexto, SolicitudIAService $solicitudes): JsonResponse
    {
        return response()->json(['data' => $this->propuestaPropia($id, $request, $contexto, $solicitudes)])
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Listar establecimientos opcionales de una propuesta.
     *
     * Establecimientos activos del destino de la propuesta que no forman parte de ella. Sus costos no se
     * incluyeron en el presupuesto calculado.
     */
    public function establecimientos(string $id, Request $request, ContextoTuristicoService $contexto, SolicitudIAService $solicitudes): JsonResponse
    {
        $propuesta = $this->propuestaPropia($id, $request, $contexto, $solicitudes);
        $destinoId = (int) $propuesta['destino_id'];
        $yaIncluidos = collect($propuesta['dias'])->flatMap(fn (array $dia): array => $dia['items'])
            ->where('entidad_tipo', 'establecimiento')->pluck('entidad_id')->map(fn ($id): string => (string) $id);
        $establecimientos = collect($contexto->establecimientosDelDestino($destinoId))
            ->reject(fn (array $lugar): bool => $yaIncluidos->containsStrict((string) $lugar['id']))
            ->values()->all();

        return response()->json(['data' => [
            'solicitud_id' => $id,
            'destino_id' => (string) $destinoId,
            'incluidos_en_presupuesto' => false,
            'mensaje' => 'Estos establecimientos son opcionales. Sus costos no se incluyeron en el presupuesto calculado para la propuesta.',
            'establecimientos' => $establecimientos,
        ]])->header('Cache-Control', 'private, no-store');
    }

    private function propuestaPropia(string $id, Request $request, ContextoTuristicoService $contexto, SolicitudIAService $solicitudes): array
    {
        $identidad = $contexto->identidad($request);
        $solicitud = $solicitudes->obtener($id, (int) $identidad['usuario_id']);
        abort_unless($solicitud !== null
            // La propuesta es del turista (usuario_id); su empresa es la del portal, no la de la identidad.
            && ($identidad['organizacion_id'] === null
                || (string) ($solicitud['organizacion_id'] ?? '') === (string) $identidad['organizacion_id'])
            && ($solicitud['tipo'] ?? null) === 'generacion_itinerario'
            && ($solicitud['estado'] ?? null) === 'completada'
            && is_array($solicitud['resultado'] ?? null), 404);

        return $solicitud['resultado'];
    }
}
