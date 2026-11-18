<?php

namespace App\Modules\Rutas\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Destinos\Models\Destino;
use App\Modules\Rutas\Models\Ruta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ConsultaRutas
{
    public function listarPublicas(array $filtros): LengthAwarePaginator
    {
        $consulta = $this->base();
        $this->aplicarVisibilidadPublica($consulta);
        $this->filtrar($consulta, $filtros);
        foreach (['duracion_min' => '>=', 'duracion_max' => '<='] as $campo => $operador) {
            if (isset($filtros[$campo]) && $filtros[$campo] !== '') {
                $consulta->where('rutas.duracion_estimada_min', $operador, $filtros[$campo]);
            }
        }
        if (isset($filtros['distancia_max']) && $filtros['distancia_max'] !== '') {
            $consulta->where('rutas.distancia_km', '<=', $filtros['distancia_max']);
        }
        foreach (['costo_min' => '>=', 'costo_max' => '<='] as $campo => $operador) {
            if (isset($filtros[$campo]) && $filtros[$campo] !== '') {
                $consulta->whereRaw("(SELECT COALESCE(SUM(a.costo_entrada), 0) FROM ruta_paradas p JOIN atractivos a ON a.id = p.atractivo_id WHERE p.ruta_id = rutas.id AND a.deleted_at IS NULL) {$operador} ?", [$filtros[$campo]]);
            }
        }

        return $consulta->orderBy('rutas.nombre')->orderBy('rutas.id')->paginate($filtros['por_pagina'] ?? 12)->appends($filtros);
    }

    public function obtenerPublica(string $id): Ruta
    {
        $this->validarId($id);
        $consulta = $this->base();
        $this->aplicarVisibilidadPublica($consulta);

        return $consulta->findOrFail($id);
    }

    public function listarDelOperador(IdentidadVerificada $identidad, array $filtros): LengthAwarePaginator
    {
        $consulta = $this->base()->whereHas('destino', fn (Builder $destino) => $destino->where('operador_id', $identidad->identificador));
        $this->filtrar($consulta, $filtros);
        if (! empty($filtros['estado'])) {
            $consulta->where('rutas.estado', $filtros['estado']);
        }

        return $consulta->orderByDesc('rutas.updated_at')->orderBy('rutas.id')->paginate($filtros['por_pagina'] ?? 15)->appends($filtros);
    }

    public function obtenerDelOperador(IdentidadVerificada $identidad, string $id): Ruta
    {
        $this->validarId($id);
        $ruta = $this->base()->findOrFail($id);
        abort_unless($ruta->destino !== null && (string) $ruta->destino->operador_id === $identidad->identificador, 403);

        return $ruta;
    }

    public function opcionesPublicas(): array
    {
        return ['destinos' => $this->destinos(Destino::query()->where('estado', 'activo'))];
    }

    public function opcionesDelOperador(IdentidadVerificada $identidad, ?string $id = null, bool $listado = false): array
    {
        $actual = $id === null ? null : $this->obtenerDelOperador($identidad, $id)->destino_id;
        $consulta = Destino::query()->where('operador_id', $identidad->identificador)
            ->where(function (Builder $destino) use ($actual, $listado): void {
                if ($listado) {
                    return;
                }
                $destino->where('estado', 'activo');
                if ($actual !== null) {
                    $destino->orWhere('id', $actual);
                }
            });
        $destinos = $this->destinos($consulta);
        $porDestino = [];
        foreach ($destinos as $destino) {
            $porDestino[$destino['id']] = [];
        }
        $atractivos = Atractivo::query()->whereIn('destino_id', $destinos->pluck('id'))
            ->where('estado', 'activo')->orderBy('nombre')->orderBy('id')->get();
        foreach ($atractivos as $atractivo) {
            $porDestino[(string) $atractivo->destino_id][] = [
                'id' => (string) $atractivo->id, 'nombre' => $atractivo->nombre,
                'costo' => (string) $atractivo->costo_entrada, 'duracion' => $atractivo->duracion_estimada_min === null ? null : (int) $atractivo->duracion_estimada_min,
                'latitud' => $atractivo->latitud, 'longitud' => $atractivo->longitud,
            ];
        }

        return ['destinos' => $destinos, 'atractivos_por_destino' => (object) $porDestino];
    }

    private function destinos(Builder $consulta): Collection
    {
        return $consulta->orderBy('nombre')->orderBy('id')->get(['id', 'nombre', 'estado'])
            ->map(fn (Destino $destino): array => ['id' => (string) $destino->id, 'nombre' => $destino->nombre, 'estado' => $destino->estado])->values();
    }

    private function base(): Builder
    {
        return Ruta::query()->with(['destino', 'paradas.atractivo'])->withCount('paradas');
    }

    private function filtrar(Builder $consulta, array $filtros): void
    {
        if (! empty($filtros['destino_id'])) {
            $consulta->where('rutas.destino_id', $filtros['destino_id']);
        }
        if (isset($filtros['buscar']) && trim($filtros['buscar']) !== '') {
            $termino = '%'.trim($filtros['buscar']).'%';
            $consulta->where(fn (Builder $busqueda) => $busqueda->where('rutas.nombre', 'ilike', $termino)->orWhere('rutas.descripcion', 'ilike', $termino));
        }
    }

    private function validarId(string $id): void
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,18}\z/D', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0), 404);
    }

    public function aplicarVisibilidadPublica(Builder $consulta): void
    {
        $conteoAtractivosValidosDistintos = <<<'SQL'
SELECT COUNT(DISTINCT atractivo.id)
FROM ruta_paradas AS parada
INNER JOIN atractivos AS atractivo ON atractivo.id = parada.atractivo_id
WHERE parada.ruta_id = rutas.id
  AND atractivo.estado = ?
  AND atractivo.deleted_at IS NULL
  AND atractivo.destino_id = rutas.destino_id
SQL;

        $conteoParadasTotales = <<<'SQL'
SELECT COUNT(*)
FROM ruta_paradas AS parada
WHERE parada.ruta_id = rutas.id
SQL;

        $consulta
            ->where('rutas.estado', 'activo')
            ->whereHas('destino', function (Builder $consulta): void {
                $consulta->where('estado', 'activo');
            })
            ->whereRaw("({$conteoAtractivosValidosDistintos}) >= 2", ['activo'])
            ->whereRaw("({$conteoParadasTotales}) = ({$conteoAtractivosValidosDistintos})", ['activo']);
    }
}
