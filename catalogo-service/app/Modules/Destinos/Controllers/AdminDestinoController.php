<?php

namespace App\Modules\Destinos\Controllers;

use App\Auth\EmpresaActual;
use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Destinos\Http\Requests\EstadoDestinoRequest;
use App\Modules\Destinos\Http\Requests\GuardarDestinoRequest;
use App\Modules\Destinos\Models\Destino;
use App\Modules\Destinos\Resources\DestinoResource;
use App\Modules\Destinos\Services\EscrituraDestinos;
use App\Modules\Destinos\Services\PortadasDestino;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

#[Group('Gestión de destinos', 'Administración de destinos (incluye inactivos).', weight: 7)]
class AdminDestinoController extends Controller
{
    public function __construct(private readonly EscrituraDestinos $escrituras, private readonly PortadasDestino $portadas) {}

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
     *
     * La portada es opcional: se sube antes con `POST /cargas/portada` y se indica aquí en `portada_carga`.
     */
    public function store(GuardarDestinoRequest $request, EmpresaActual $empresa): JsonResponse
    {
        $this->exigirEmpresa($empresa);

        $destino = $this->escrituras->crear($this->identidad($request), $request->validated());

        return (new DestinoResource($destino->refresh()))->response()->setStatusCode(201);
    }

    /**
     * Actualizar un destino.
     *
     * `portada_carga` reemplaza la portada y `quitar_portada` la elimina; sin ninguno, la portada no cambia.
     */
    public function update(GuardarDestinoRequest $request, int $id, EmpresaActual $empresa): DestinoResource
    {
        $this->exigirEmpresa($empresa);
        $destino = $this->escrituras->actualizar($this->identidad($request), $id, $request->validated());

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

    /**
     * Subir una portada temporal.
     *
     * El cuerpo es la imagen (JPG, PNG o WebP, hasta 5120 KB). Devuelve un identificador de carga, válido una
     * hora, que se usa después en `portada_carga`.
     */
    public function cargar(Request $request, EmpresaActual $empresa): JsonResponse
    {
        $this->exigirEmpresa($empresa);

        return response()->json(['data' => $this->portadas->recibir($this->identidad($request), $request)], 201);
    }

    private function identidad(Request $request): IdentidadVerificada
    {
        $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
        abort_unless($identidad instanceof IdentidadVerificada, 401);

        return $identidad;
    }

    /** El administrador de la plataforma solo consulta: cada empresa gestiona sus destinos. */
    private function exigirEmpresa(EmpresaActual $empresa): void
    {
        abort_if($empresa->id() === null, 403, 'Un destino se gestiona desde la cuenta de una empresa.');
    }
}
