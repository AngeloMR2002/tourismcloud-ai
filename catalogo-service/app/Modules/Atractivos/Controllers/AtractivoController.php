<?php

namespace App\Modules\Atractivos\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Atractivos\Models\Atractivo;
use Illuminate\Http\JsonResponse;

class AtractivoController extends Controller
{
    public function index(): JsonResponse
    {
        $atractivos = Atractivo::query()
            ->orderByDesc('created_at')
            ->paginate(10);

        return response()->json([
            'data' => $atractivos,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $atractivo = Atractivo::query()->findOrFail($id);

        return response()->json([
            'data' => $atractivo,
        ]);
    }
}
