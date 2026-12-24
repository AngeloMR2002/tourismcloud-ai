<?php

namespace App\Modules\Catalogo\Controllers;

use App\Auth\IdentidadVerificada;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Actividades\Models\Actividad;
use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Atractivos\Models\CategoriaInteres;
use App\Modules\Destinos\Models\Destino;
use App\Modules\Establecimientos\Models\Establecimiento;
use App\Modules\Rutas\Models\Ruta;
use App\Modules\Rutas\Services\ConsultaRutas;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

#[Group('Consulta interna', 'Búsqueda por IDs o filtros para otros servicios.', weight: 12)]
class ConsultaCatalogoController extends Controller
{
    /**
     * Buscar recursos del catálogo por IDs o filtros.
     *
     * Usada por backend e itinerary-service para resolver destinos, categorías, atractivos, actividades, establecimientos y rutas. Pagina de 100 en 100.
     * Con `asignados=1`, los destinos se limitan a los asignados al operador de la identidad firmada (sin resultados para otros roles).
     */
    public function __invoke(Request $request, string $tipo): JsonResponse
    {
        $filtros = $request->validate([
            'ids' => ['sometimes', 'array', 'list', 'min:1', 'max:100'], 'ids.*' => ['bail', 'integer', 'min:1', 'max:9223372036854775807', 'distinct'],
            'destino_id' => ['bail', 'sometimes', 'integer', 'min:1', 'max:9223372036854775807'],
            'organizacion_id' => ['bail', 'sometimes', 'integer', 'min:1', 'max:9223372036854775807'],
            'activos' => ['sometimes', 'boolean'], 'visibles' => ['sometimes', 'boolean'], 'asignados' => ['sometimes', 'boolean'], 'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $clase = match ($tipo) {
            'destino' => Destino::class, 'categoria' => CategoriaInteres::class, 'atractivo' => Atractivo::class, 'actividad' => Actividad::class, 'establecimiento' => Establecimiento::class, 'ruta' => Ruta::class, default => abort(404)
        };
        $consulta = $clase::query();
        if (isset($filtros['ids'])) {
            $consulta->whereIn('id', $filtros['ids']);
        }
        if (isset($filtros['organizacion_id']) && $tipo !== 'categoria') {
            $consulta->where('organizacion_id', $filtros['organizacion_id']);
        }
        if ($request->boolean('asignados') && $tipo === 'destino') {
            // El operador sale de la identidad firmada, nunca de un parámetro: otro rol no tiene destinos asignados.
            $identidad = $request->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
            $operador = $identidad instanceof IdentidadVerificada && $identidad->rol === 'operador_turistico' ? $identidad->identificador : null;
            $consulta->where('operador_id', $operador)->whereNotNull('operador_id');
        }
        if (isset($filtros['destino_id']) && ! in_array($tipo, ['destino', 'categoria'], true)) {
            $consulta->where('destino_id', $filtros['destino_id']);
        }
        if (($request->boolean('activos') || $request->boolean('visibles')) && $tipo !== 'categoria') {
            $consulta->where('estado', 'activo');
        }
        if ($request->boolean('visibles') && $tipo === 'ruta') {
            app(ConsultaRutas::class)->aplicarVisibilidadPublica($consulta);
        }
        if ($request->boolean('visibles') && $tipo === 'actividad') {
            $consulta->whereHas('destino', fn ($q) => $q->where('estado', 'activo'));
        }
        if (! in_array($tipo, ['destino', 'categoria'], true)) {
            $consulta->with('destino');
        }
        if (in_array($tipo, ['atractivo', 'actividad', 'establecimiento'], true)) {
            $consulta->with('categorias');
        }
        if (in_array($tipo, ['atractivo', 'establecimiento'], true)) {
            $consulta->withCount('valoraciones')->withAvg('valoraciones', 'puntuacion');
        }
        if ($tipo === 'ruta') {
            $consulta->with('paradas.atractivo')->withCount('paradas');
        }
        $pagina = $consulta->orderBy('nombre')->orderBy('id')->paginate(100);
        $horarios = collect();
        if (in_array($tipo, ['atractivo', 'establecimiento'], true) || ($tipo === 'actividad' && $pagina->getCollection()->contains(fn ($modelo) => (bool) $modelo->horarios_configurados))) {
            $horarios = DB::table('horarios')->whereIn($tipo.'_id', $pagina->getCollection()->pluck('id'))->get()->groupBy($tipo.'_id');
        }
        $pagina->through(function ($modelo) use ($tipo, $horarios): array {
            $datos = Arr::only($modelo->getAttributes(), ['nombre', 'descripcion', 'pais', 'region', 'ciudad', 'tipo', 'direccion', 'latitud', 'longitud', 'costo', 'costo_entrada', 'duracion_estimada_min', 'distancia_km', 'rango_precio', 'estado', 'imagen_portada']);
            $datos['id'] = (string) $modelo->id;
            $datos['tipo_catalogo'] = $tipo;
            if (($modelo->getAttributes()['organizacion_id'] ?? null) !== null) {
                $datos['organizacion_id'] = (string) $modelo->getAttributes()['organizacion_id'];
            }
            if ($tipo === 'destino' && ($modelo->getAttributes()['operador_id'] ?? null) !== null) {
                // Lo usa el backend para avisar al operador asignado cuando llega un viaje enviado.
                $datos['operador_id'] = (string) $modelo->getAttributes()['operador_id'];
            }
            if ($modelo->destino_id !== null) {
                $datos['destino_id'] = (string) $modelo->destino_id;
            }
            if ($modelo->relationLoaded('destino')) {
                $datos['destino'] = $modelo->destino === null ? null : ['id' => (string) $modelo->destino->id, 'nombre' => $modelo->destino->nombre, 'estado' => $modelo->destino->estado];
            }
            if ($modelo->relationLoaded('categorias')) {
                $datos['categorias'] = $modelo->categorias->map(fn ($c) => ['id' => (string) $c->id, 'nombre' => $c->nombre])->values();
            }
            if (in_array($tipo, ['atractivo', 'establecimiento'], true)) {
                $datos['total_resenas'] = (int) $modelo->valoraciones_count;
                $datos['promedio_puntuacion'] = round((float) $modelo->valoraciones_avg_puntuacion, 1);
                $datos['horarios'] = [];
                foreach ($horarios->get($modelo->id, collect()) as $h) {
                    $datos['horarios'][$h->dia] = ['abre' => substr($h->hora_inicio, 0, 5), 'cierra' => substr($h->hora_fin, 0, 5)];
                }
            }
            if ($tipo === 'actividad') {
                $datos['horarios_configurados'] = (bool) $modelo->horarios_configurados;
                $datos['horarios'] = [];
                foreach ($horarios->get($modelo->id, collect()) as $h) {
                    $datos['horarios'][$h->dia] = ['abre' => substr($h->hora_inicio, 0, 5), 'cierra' => substr($h->hora_fin, 0, 5)];
                }
            }
            $datos['portada_url'] = null;
            if (in_array($tipo, ['ruta', 'actividad', 'destino'], true)) {
                $datos['portada_url'] = $modelo->portada_url;
            } elseif (in_array($tipo, ['atractivo', 'establecimiento'], true) && is_string($modelo->imagen_portada) && preg_match('~\A(?:atractivos|establecimientos)/(?:portadas|galeria)/[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp|avif|jfif)\z~D', $modelo->imagen_portada)) {
                /** @var FilesystemAdapter $disco */
                $disco = Storage::disk('public');
                $datos['portada_url'] = $disco->url($modelo->imagen_portada);
            }
            if ($tipo === 'ruta') {
                $datos['paradas_count'] = (int) $modelo->paradas_count;
                $datos['costo_entradas_referencial'] = $modelo->costo_entradas_referencial;
            }

            return $datos;
        });

        return response()->json(['data' => $pagina]);
    }
}
