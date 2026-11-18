<?php

namespace App\Modules\Valoraciones\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\ExtractorJsonAdministrativo;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Valoraciones\Http\Requests\ResumenesValoracionesRequest;
use App\Modules\Valoraciones\Resources\ValoracionResource;
use App\Modules\Valoraciones\Services\ConsultaValoraciones;
use App\Modules\Valoraciones\Services\EscrituraValoraciones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValoracionController extends Controller
{
    public function __construct(private readonly ConsultaValoraciones $consultas, private readonly EscrituraValoraciones $escrituras, private readonly ExtractorJsonAdministrativo $extractor) {}

    public function show(Request $request, string $tipo, string $recursoId): JsonResponse
    {
        $datos = $this->consultas->detalle($tipo, $recursoId);
        $datos['valoraciones'] = ValoracionResource::collection($datos['valoraciones'])->resolve($request);

        return response()->json(['data' => $datos]);
    }

    public function resumenes(ResumenesValoracionesRequest $request): JsonResponse
    {
        $datos = $request->validated();

        return response()->json(['data' => $this->consultas->resumenes($datos['tipo'], $datos['ids'])]);
    }

    public function mia(Request $request, string $tipo, string $recursoId): JsonResponse
    {
        $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
        abort_unless($identidad instanceof IdentidadVerificada, 401);
        $valoracion = $this->consultas->propia($identidad, $tipo, $recursoId);

        return response()->json(['data' => $valoracion === null ? null : (new ValoracionResource($valoracion))->resolve($request)]);
    }

    public function guardar(Request $request, string $tipo, string $recursoId): JsonResponse
    {
        $valoracion = $this->escrituras->guardar($this->identidad($request), $tipo, $recursoId, $this->extractor->extraer($request));

        return (new ValoracionResource($valoracion))->response()->setStatusCode($valoracion->wasRecentlyCreated ? 201 : 200);
    }

    public function eliminar(Request $request, string $id): Response
    {
        $this->escrituras->eliminar($this->identidad($request), $id);

        return response()->noContent();
    }

    public function moderar(Request $request, string $id): Response
    {
        $this->escrituras->eliminar($this->identidad($request), $id, true);

        return response()->noContent();
    }

    private function identidad(Request $request): IdentidadVerificada
    {
        $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
        abort_unless($identidad instanceof IdentidadVerificada, 401);

        return $identidad;
    }
}
