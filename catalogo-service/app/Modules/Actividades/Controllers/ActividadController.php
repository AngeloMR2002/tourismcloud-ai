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

    public function show(string $id): JsonResponse
    {
        abort_unless(
            preg_match('/\A[1-9][0-9]{0,18}\z/D', $id) === 1
                && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0),
            404
        );
        $actividad = $this->actividadService->obtenerDelCatalogo((int) $id);
        $actividad->append(['portada_url', 'ubicacion_url', 'horarios']);

        return response()->json([
            'data' => $actividad,
        ]);
    }
}
