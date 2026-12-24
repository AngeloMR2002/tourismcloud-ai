<?php

namespace App\Modules\Destinos\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Destinos\Models\Destino;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Destinos', 'Consulta pública de destinos.', weight: 1)]
class DestinoController extends Controller
{
    /**
     * Listar destinos.
     */
    public function index(): JsonResponse
    {
        $destinos = Destino::query()
            ->orderByDesc('created_at')
            ->paginate(10);

        return response()->json([
            'data' => $destinos,
        ]);
    }

    /**
     * Consultar un destino.
     */
    public function show(int $id): JsonResponse
    {
        $destino = Destino::query()->findOrFail($id);

        return response()->json([
            'data' => $destino,
        ]);
    }
}
