<?php

namespace App\Modules\Destinos\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Destinos\Http\Requests\EstadoDestinoRequest;
use App\Modules\Destinos\Http\Requests\GuardarDestinoRequest;
use App\Modules\Destinos\Models\Destino;
use App\Modules\Destinos\Resources\DestinoResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminDestinoController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return DestinoResource::collection(
            Destino::query()->orderByDesc('created_at')->orderByDesc('id')->paginate(10)
        );
    }

    public function show(int $id): DestinoResource
    {
        return new DestinoResource(Destino::query()->findOrFail($id));
    }

    public function store(GuardarDestinoRequest $request): JsonResponse
    {
        $destino = Destino::query()->create($request->validated());

        return (new DestinoResource($destino->refresh()))->response()->setStatusCode(201);
    }

    public function update(GuardarDestinoRequest $request, int $id): DestinoResource
    {
        $destino = Destino::query()->findOrFail($id);
        $destino->update($request->validated());

        return new DestinoResource($destino->refresh());
    }

    public function estado(EstadoDestinoRequest $request, int $id): DestinoResource
    {
        $destino = Destino::query()->findOrFail($id);
        $destino->update($request->validated());

        return new DestinoResource($destino->refresh());
    }
}
