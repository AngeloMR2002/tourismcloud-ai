<?php

namespace App\Modules\Establecimientos\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Establecimientos\Models\Establecimiento;
use Illuminate\Http\JsonResponse;

class EstablecimientoController extends Controller
{
    public function index(): JsonResponse
    {
        $establecimientos = Establecimiento::query()
            ->orderByDesc('created_at')
            ->paginate(10);

        return response()->json([
            'data' => $establecimientos,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $establecimiento = Establecimiento::query()->findOrFail($id);

        return response()->json([
            'data' => $establecimiento,
        ]);
    }
}
