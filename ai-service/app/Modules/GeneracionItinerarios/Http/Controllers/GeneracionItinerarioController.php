<?php

namespace App\Modules\GeneracionItinerarios\Http\Controllers;

use App\Modules\GeneracionItinerarios\Http\Requests\GenerarItinerarioRequest;
use App\Modules\GeneracionItinerarios\Services\ContextoTuristicoService;
use App\Modules\GeneracionItinerarios\Services\GeneracionItinerarioService;
use App\Modules\SolicitudesIA\Services\SolicitudIAService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GeneracionItinerarioController
{
    public function generar(GenerarItinerarioRequest $request, GeneracionItinerarioService $servicio): JsonResponse
    {
        return response()->json($servicio->generar($request->validated(), $request), 201)
            ->header('Cache-Control', 'private, no-store');
    }

    public function mostrar(string $id, Request $request, ContextoTuristicoService $contexto, SolicitudIAService $solicitudes): JsonResponse
    {
        $identidad = $contexto->contextoTurista($request)['identidad'];
        $solicitud = $solicitudes->obtener($id, (int) $identidad['usuario_id']);
        abort_unless($solicitud !== null
            && (string) ($solicitud['organizacion_id'] ?? '') === (string) $identidad['organizacion_id']
            && ($solicitud['tipo'] ?? null) === 'generacion_itinerario'
            && ($solicitud['estado'] ?? null) === 'completada'
            && is_array($solicitud['resultado'] ?? null), 404);

        return response()->json(['data' => $solicitud['resultado']])->header('Cache-Control', 'private, no-store');
    }
}
