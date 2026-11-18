<?php

namespace App\Modules\Establecimientos\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establecimientos\Http\Requests\FiltroEstablecimientoRequest;
use App\Modules\Establecimientos\Resources\EstablecimientoResource;
use App\Modules\Establecimientos\Services\ConsultaEstablecimientos;
use Illuminate\Http\JsonResponse;

class EstablecimientoController extends Controller
{
    public function __construct(private readonly ConsultaEstablecimientos $consultas) {}

    public function index(FiltroEstablecimientoRequest $request): JsonResponse
    {
        $establecimientos = $this->consultas->listarPublicos($request->validated());
        $establecimientos->through(fn ($establecimiento) => new EstablecimientoResource($establecimiento));

        return response()->json([
            'data' => $establecimientos,
        ]);
    }

    public function show(string $id): EstablecimientoResource
    {
        return new EstablecimientoResource($this->consultas->obtenerPublico($id));
    }

    public function opciones(): JsonResponse
    {
        return response()->json(['data' => $this->consultas->opciones()]);
    }
}
