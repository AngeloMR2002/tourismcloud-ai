<?php

namespace App\Modules\Destinos\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Destinos\Models\Destino;
use Illuminate\Http\JsonResponse;

class DestinoController extends Controller
{
    public function index(): JsonResponse
    {
        $destinos = Destino::query()
            ->orderByDesc('created_at')
            ->paginate(10);

        return response()->json([
            'data' => $destinos,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $destino = Destino::query()->findOrFail($id);

        return response()->json([
            'data' => $destino,
        ]);
    }
}
