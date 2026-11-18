<?php

namespace App\Modules\Establecimientos\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\ExtractorJsonAdministrativo;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Establecimientos\Http\Requests\FiltroProveedorEstablecimientoRequest;
use App\Modules\Establecimientos\Resources\EstablecimientoResource;
use App\Modules\Establecimientos\Services\CargasEstablecimiento;
use App\Modules\Establecimientos\Services\ConsultaEstablecimientos;
use App\Modules\Establecimientos\Services\EscrituraEstablecimientos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class ProveedorEstablecimientoController extends Controller
{
    public function __construct(
        private readonly ConsultaEstablecimientos $consultas,
        private readonly EscrituraEstablecimientos $escrituras,
        private readonly CargasEstablecimiento $cargas,
        private readonly ExtractorJsonAdministrativo $extractor,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $establecimiento = $this->escrituras->crear($this->identidad($request), $this->extractor->extraer($request));

        return (new EstablecimientoResource($establecimiento))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): EstablecimientoResource
    {
        return new EstablecimientoResource($this->escrituras->actualizar($this->identidad($request), $id, $this->extractor->extraer($request)));
    }

    public function estado(Request $request, string $id): EstablecimientoResource
    {
        return new EstablecimientoResource($this->escrituras->estado($this->identidad($request), $id, $this->extractor->extraer($request)));
    }

    public function destroy(Request $request, string $id): Response
    {
        $this->escrituras->eliminar($this->identidad($request), $id);

        return response()->noContent();
    }

    public function cargar(Request $request, string $tipo): JsonResponse
    {
        return response()->json(['data' => $this->cargas->recibir($this->identidad($request), $request, $tipo)], 201);
    }

    public function portada(Request $request, string $id): EstablecimientoResource
    {
        $identidad = $this->identidad($request);
        $this->consultas->obtenerDelProveedor($identidad, $id);
        $carga = $this->cargas->recibir($identidad, $request, 'portada');

        return new EstablecimientoResource($this->escrituras->actualizar($identidad, $id, ['portada_carga' => $carga['id']]));
    }

    public function imagenes(Request $request, string $id): EstablecimientoResource
    {
        return new EstablecimientoResource($this->escrituras->agregarImagenes($this->identidad($request), $id, $this->extractor->extraer($request)));
    }

    public function eliminarImagen(Request $request, string $id, string $imagenId): Response
    {
        $this->escrituras->eliminarImagen($this->identidad($request), $id, $imagenId);

        return response()->noContent();
    }

    public function index(FiltroProveedorEstablecimientoRequest $request): AnonymousResourceCollection
    {
        return EstablecimientoResource::collection($this->consultas->listarDelProveedor($this->identidad($request), $request->validated()));
    }

    public function show(Request $request, string $id): EstablecimientoResource
    {
        return new EstablecimientoResource($this->consultas->obtenerDelProveedor($this->identidad($request), $id));
    }

    public function opciones(Request $request): JsonResponse
    {
        $this->identidad($request);

        return response()->json(['data' => $this->consultas->opciones()]);
    }

    private function identidad(Request $request): IdentidadVerificada
    {
        $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
        abort_unless($identidad instanceof IdentidadVerificada, 401);

        return $identidad;
    }
}
