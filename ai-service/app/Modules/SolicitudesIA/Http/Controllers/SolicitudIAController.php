<?php

namespace App\Modules\SolicitudesIA\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SolicitudesIA\Services\SolicitudIAService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SolicitudIAController extends Controller
{
    public function __construct(
        private readonly SolicitudIAService $servicio
    ) {}

    public function store(Request $request): JsonResponse
    {
        $identidad = $request->attributes->get('identidad_servicio');

        if (!is_array($identidad)) {
            return response()->json([
                'message' => 'Identidad no autenticada.',
            ], 401);
        }

        $usuarioId = (int) ($identidad['usuario_id'] ?? 0);
        $organizacionId = $identidad['organizacion_id'] ?? null;

        if ($usuarioId <= 0) {
            return response()->json([
                'message' => 'Identidad de usuario inválida.',
            ], 401);
        }

        $validador = Validator::make($request->all(), [
            'tipo' => ['required', 'string', 'max:100'],
            'entrada' => ['required', 'array'],
        ]);

        if ($validador->fails()) {
            return response()->json([
                'message' => 'Datos de solicitud inválidos.',
                'errors' => $validador->errors(),
            ], 422);
        }

        $datos = $validador->validated();

        $solicitudId = $this->servicio->registrar(
            $usuarioId,
            $organizacionId === null
                ? null
                : (int) $organizacionId,
            $datos['tipo'],
            $datos['entrada']
        );

        return response()->json([
            'message' => 'Solicitud registrada correctamente.',
            'solicitud_id' => $solicitudId,
            'estado' => 'pendiente',
        ], 201);
    }

    public function show(
        Request $request,
        string $id
    ): JsonResponse {
        $identidad = $request->attributes->get('identidad_servicio');

        if (!is_array($identidad)) {
            return response()->json([
                'message' => 'Identidad no autenticada.',
            ], 401);
        }

        $usuarioId = (int) ($identidad['usuario_id'] ?? 0);

        if ($usuarioId <= 0) {
            return response()->json([
                'message' => 'Identidad de usuario inválida.',
            ], 401);
        }

        $solicitud = $this->servicio->obtener(
            $id,
            $usuarioId
        );

        if ($solicitud === null) {
            return response()->json([
                'message' => 'Solicitud no encontrada.',
            ], 404);
        }

        return response()->json([
            'data' => $solicitud,
        ]);
    }
}
