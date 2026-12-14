<?php

namespace App\Modules\Destinos\Controllers;

use App\Auth\EmpresaActual;
use App\Http\Controllers\Controller;
use App\Modules\Destinos\Http\Requests\EstadoDestinoRequest;
use App\Modules\Destinos\Http\Requests\GuardarDestinoRequest;
use App\Modules\Destinos\Models\Destino;
use App\Modules\Destinos\Resources\DestinoResource;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

#[Group('Gestión de destinos', 'Administración de destinos (incluye inactivos).', weight: 7)]
class AdminDestinoController extends Controller
{
    /**
     * Listar destinos para administración.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return DestinoResource::collection(
            Destino::query()->orderByDesc('created_at')->orderByDesc('id')->paginate(10)
        );
    }

    /**
     * Consultar un destino para administración.
     */
    public function show(int $id): DestinoResource
    {
        return new DestinoResource(Destino::query()->findOrFail($id));
    }

    /**
     * Crear un destino.
     */
    public function store(GuardarDestinoRequest $request, EmpresaActual $empresa): JsonResponse
    {
        $this->exigirEmpresa($empresa);

        $destino = Destino::query()->create($request->validated());

        return (new DestinoResource($destino->refresh()))->response()->setStatusCode(201);
    }

    /**
     * Actualizar un destino.
     */
    public function update(GuardarDestinoRequest $request, int $id, EmpresaActual $empresa): DestinoResource
    {
        $this->exigirEmpresa($empresa);
        $destino = Destino::query()->findOrFail($id);
        $destino->update($request->validated());

        return new DestinoResource($destino->refresh());
    }

    /**
     * Cambiar el estado de un destino.
     */
    public function estado(EstadoDestinoRequest $request, int $id, EmpresaActual $empresa): DestinoResource
    {
        $this->exigirEmpresa($empresa);
        $destino = Destino::query()->findOrFail($id);
        $destino->update($request->validated());

        return new DestinoResource($destino->refresh());
    }

    /** El administrador de la plataforma solo consulta: cada empresa gestiona sus destinos. */
    private function exigirEmpresa(EmpresaActual $empresa): void
    {
        abort_if($empresa->id() === null, 403, 'Un destino se gestiona desde la cuenta de una empresa.');
    }
}
