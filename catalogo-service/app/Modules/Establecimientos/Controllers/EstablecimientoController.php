<?php

namespace App\Modules\Establecimientos\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establecimientos\Http\Requests\FiltroEstablecimientoRequest;
use App\Modules\Establecimientos\Resources\EstablecimientoResource;
use App\Modules\Establecimientos\Services\ConsultaEstablecimientos;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Establecimientos', 'Consulta pública de establecimientos.', weight: 3)]
class EstablecimientoController extends Controller
{
    public function __construct(private readonly ConsultaEstablecimientos $consultas) {}

    /**
     * Listar establecimientos.
     */
    public function index(FiltroEstablecimientoRequest $request): JsonResponse
    {
        $establecimientos = $this->consultas->listarPublicos($request->validated());
        $establecimientos->through(fn ($establecimiento) => new EstablecimientoResource($establecimiento));

        return response()->json([
            'data' => $establecimientos,
        ]);
    }

    /**
     * Consultar un establecimiento.
     */
    public function show(string $id): EstablecimientoResource
    {
        return new EstablecimientoResource($this->consultas->obtenerPublico($id));
    }

    /**
     * Listar opciones de filtro.
     */
    public function opciones(): JsonResponse
    {
        return response()->json(['data' => $this->consultas->opciones()]);
    }
}
