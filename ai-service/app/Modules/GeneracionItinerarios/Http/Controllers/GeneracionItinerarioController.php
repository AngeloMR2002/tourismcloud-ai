<?php

namespace App\Modules\GeneracionItinerarios\Http\Controllers;

use App\Modules\GeneracionItinerarios\Http\Requests\GenerarItinerarioRequest;
use App\Modules\GeneracionItinerarios\Services\ContextoTuristicoService;
use App\Modules\GeneracionItinerarios\Services\GeneracionItinerarioService;
use App\Modules\GeneracionItinerarios\Services\InterpretadorIndicaciones;
use App\Modules\SolicitudesIA\Services\SolicitudIAService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GeneracionItinerarioController
{
    public function generar(GenerarItinerarioRequest $request, GeneracionItinerarioService $servicio, InterpretadorIndicaciones $interprete): JsonResponse
    {
        return response()->json($servicio->generar($request->validated(), $request, $interprete), 201)
            ->header('Cache-Control', 'private, no-store');
    }

    public function mostrar(string $id, Request $request, ContextoTuristicoService $contexto, SolicitudIAService $solicitudes): JsonResponse
    {
        return response()->json(['data' => $this->propuestaPropia($id, $request, $contexto, $solicitudes)])
            ->header('Cache-Control', 'private, no-store');
    }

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
        $identidad = $contexto->contextoTurista($request)['identidad'];
        $solicitud = $solicitudes->obtener($id, (int) $identidad['usuario_id']);
        abort_unless($solicitud !== null
            && (string) ($solicitud['organizacion_id'] ?? '') === (string) $identidad['organizacion_id']
            && ($solicitud['tipo'] ?? null) === 'generacion_itinerario'
            && ($solicitud['estado'] ?? null) === 'completada'
            && is_array($solicitud['resultado'] ?? null), 404);

        return $solicitud['resultado'];
    }
}
