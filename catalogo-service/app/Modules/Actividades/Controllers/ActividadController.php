<?php

namespace App\Modules\Actividades\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Actividades\Http\Requests\FiltroCatalogoActividadRequest;
use App\Modules\Actividades\Models\Actividad;
use App\Modules\Actividades\Services\ActividadService;
use App\Modules\Actividades\Services\HorariosActividad;
use Illuminate\Http\JsonResponse;

class ActividadController extends Controller
{
    public function __construct(protected ActividadService $actividadService) {}

    public function index(FiltroCatalogoActividadRequest $request): JsonResponse
    {
        $actividades = $this->actividadService->listarCatalogo($request->validated());
        app(HorariosActividad::class)->cargar($actividades->getCollection());
        $actividades->through(fn (Actividad $actividad): Actividad => $actividad->append([
            'portada_url',
            'ubicacion_url', 'horarios',
        ]));

        return response()->json([
            'data' => $actividades,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $actividad = $this->actividadService->obtenerDelCatalogo($id);
        $actividad->append(['portada_url', 'ubicacion_url', 'horarios']);

        return response()->json([
            'data' => $actividad,
        ]);
    }
}
