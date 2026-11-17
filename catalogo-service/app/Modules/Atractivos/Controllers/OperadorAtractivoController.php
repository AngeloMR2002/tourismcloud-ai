<?php

namespace App\Modules\Atractivos\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\ExtractorJsonAdministrativo;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Atractivos\Http\Requests\FiltroOperadorAtractivoRequest;
use App\Modules\Atractivos\Models\CategoriaInteres;
use App\Modules\Atractivos\Resources\AtractivoResource;
use App\Modules\Atractivos\Services\CargasAtractivo;
use App\Modules\Atractivos\Services\ConsultaAtractivos;
use App\Modules\Atractivos\Services\EscrituraAtractivos;
use App\Modules\Destinos\Models\Destino;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class OperadorAtractivoController extends Controller
{
    public function __construct(
        private readonly ConsultaAtractivos $consultas,
        private readonly EscrituraAtractivos $escrituras,
        private readonly CargasAtractivo $cargas,
        private readonly ExtractorJsonAdministrativo $extractor,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $atractivo = $this->escrituras->crear($this->identidad($request), $this->extractor->extraer($request));

        return (new AtractivoResource($atractivo))->response()->setStatusCode(201);
    }

    public function update(Request $request, int $id): AtractivoResource
    {
        return new AtractivoResource($this->escrituras->actualizar($this->identidad($request), $id, $this->extractor->extraer($request)));
    }

    public function estado(Request $request, int $id): AtractivoResource
    {
        return new AtractivoResource($this->escrituras->estado($this->identidad($request), $id, $this->extractor->extraer($request)));
    }

    public function destroy(Request $request, int $id): Response
    {
        $this->escrituras->eliminar($this->identidad($request), $id);

        return response()->noContent();
    }

    public function cargar(Request $request, string $tipo): JsonResponse
    {
        return response()->json(['data' => $this->cargas->recibir($this->identidad($request), $request, $tipo)], 201);
    }

    public function portada(Request $request, int $id): AtractivoResource
    {
        $identidad = $this->identidad($request);
        $this->consultas->obtenerDelOperador($identidad, $id);
        $carga = $this->cargas->recibir($identidad, $request, 'portada');

        return new AtractivoResource($this->escrituras->actualizar($identidad, $id, ['portada_carga' => $carga['id']]));
    }

    public function imagenes(Request $request, int $id): AtractivoResource
    {
        return new AtractivoResource($this->escrituras->agregarImagenes($this->identidad($request), $id, $this->extractor->extraer($request)));
    }

    public function eliminarImagen(Request $request, int $id, int $imagenId): Response
    {
        $this->escrituras->eliminarImagen($this->identidad($request), $id, $imagenId);

        return response()->noContent();
    }

    public function index(FiltroOperadorAtractivoRequest $request): AnonymousResourceCollection
    {
        return AtractivoResource::collection($this->consultas->listarDelOperador($this->identidad($request), $request->validated()));
    }

    public function show(Request $request, int $id): AtractivoResource
    {
        return new AtractivoResource($this->consultas->obtenerDelOperador($this->identidad($request), $id));
    }

    public function opciones(Request $request): JsonResponse
    {
        $identidad = $this->identidad($request);

        return response()->json(['data' => [
            'destinos' => Destino::query()->where('operador_id', $identidad->identificador)->orderBy('nombre')->orderBy('id')
                ->get(['id', 'nombre', 'estado'])->map(fn ($destino) => [
                    'id' => (string) $destino->id, 'nombre' => $destino->nombre, 'estado' => $destino->estado,
                ])->values(),
            'categorias' => CategoriaInteres::query()->orderBy('nombre')->orderBy('id')->get(['id', 'nombre'])
                ->map(fn ($categoria) => ['id' => (string) $categoria->id, 'nombre' => $categoria->nombre])->values(),
        ]]);
    }

    private function identidad(Request $request): IdentidadVerificada
    {
        $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
        abort_unless($identidad instanceof IdentidadVerificada, 401);

        return $identidad;
    }
}
