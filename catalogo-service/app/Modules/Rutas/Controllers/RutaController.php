<?php

namespace App\Modules\Rutas\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Rutas\Models\Ruta;
use Illuminate\Http\JsonResponse;

class RutaController extends Controller
{
    public function index(): JsonResponse
    {
        $rutas = Ruta::query()
            ->orderByDesc('created_at')
            ->paginate(10);

        return response()->json([
            'data' => $rutas,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $ruta = Ruta::query()->findOrFail($id);

        return response()->json([
            'data' => $ruta,
        ]);
    }
}
