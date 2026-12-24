<?php

namespace App\Modules\Actividades\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Actividades\Services\AutorizacionActividad;
use App\Modules\Atractivos\Models\CategoriaInteres;
use App\Modules\Destinos\Models\Destino;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Opciones de los formularios de Actividades, bajo identidad firmada. */
#[Group('Gestión de actividades', 'Actividades del operador activo: alta, edición, estado y portada.', weight: 10)]
final class OperadorActividadOpcionesController extends Controller
{
    public function __construct(private readonly AutorizacionActividad $autorizacion) {}

    /**
     * Listar los destinos del operador.
     */
    public function destinos(Request $request): JsonResponse
    {
        $identidad = $this->identidad($request);

        $destinos = Destino::query()
            ->where('operador_id', $identidad->identificador)
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'estado'])
            ->map(static fn (Destino $destino): array => [
                'id' => (string) $destino->getKey(),
                'nombre' => $destino->nombre,
                'estado' => $destino->estado,
            ])->values()->all();

        return response()->json(['data' => $destinos]);
    }

    /**
     * Listar las categorías de interés.
     */
    public function categorias(Request $request): JsonResponse
    {
        $this->identidad($request);

        $categorias = CategoriaInteres::query()->orderBy('nombre')
            ->get(['id', 'nombre'])
            ->map(static fn (CategoriaInteres $categoria): array => [
                'id' => (string) $categoria->getKey(),
                'nombre' => $categoria->nombre,
            ])->values()->all();

        return response()->json(['data' => $categorias]);
    }

    private function identidad(Request $request): IdentidadVerificada
    {
        $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
        abort_unless($identidad instanceof IdentidadVerificada, 401);
        $this->autorizacion->exigirOperadorActivo($identidad);

        return $identidad;
    }
}
