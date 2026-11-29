<?php

namespace App\Modules\Atractivos\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Atractivos\Http\Requests\FiltroAtractivoRequest;
use App\Modules\Atractivos\Models\CategoriaInteres;
use App\Modules\Atractivos\Resources\AtractivoResource;
use App\Modules\Atractivos\Services\ConsultaAtractivos;
use App\Modules\Destinos\Models\Destino;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Atractivos', 'Consulta pública de atractivos activos de destinos activos.', weight: 2)]
class AtractivoController extends Controller
{
    public function __construct(private readonly ConsultaAtractivos $consultas) {}

    /**
     * Listar atractivos.
     */
    public function index(FiltroAtractivoRequest $request): JsonResponse
    {
        $atractivos = $this->consultas->listarPublicos($request->validated());
        $atractivos->through(fn ($atractivo) => new AtractivoResource($atractivo));

        return response()->json([
            'data' => $atractivos,
        ]);
    }

    /**
     * Consultar un atractivo con sus horarios e imágenes.
     */
    public function show(int $id): AtractivoResource
    {
        return new AtractivoResource($this->consultas->obtenerPublico($id));
    }

    /**
     * Listar opciones de filtro (destinos y categorías).
     */
    public function opciones(): JsonResponse
    {
        return response()->json(['data' => [
            'destinos' => Destino::query()->orderBy('nombre')->orderBy('id')->get(['id', 'nombre', 'estado'])
                ->map(fn ($destino) => ['id' => (string) $destino->id, 'nombre' => $destino->nombre, 'estado' => $destino->estado])->values(),
            'categorias' => CategoriaInteres::query()->orderBy('nombre')->orderBy('id')->get(['id', 'nombre'])
                ->map(fn ($categoria) => ['id' => (string) $categoria->id, 'nombre' => $categoria->nombre])->values(),
        ]]);
    }
}
