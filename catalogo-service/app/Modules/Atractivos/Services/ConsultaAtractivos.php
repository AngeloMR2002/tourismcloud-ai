<?php

namespace App\Modules\Atractivos\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Atractivos\Models\Atractivo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ConsultaAtractivos
{
    public function listarPublicos(array $filtros): LengthAwarePaginator
    {
        return $this->filtrar($this->base()->where('estado', 'activo'), $filtros)
            ->paginate($filtros['por_pagina'] ?? 15)->appends($filtros);
    }

    public function obtenerPublico(int $id): Atractivo
    {
        return $this->detalle($this->base()->where('estado', 'activo')->findOrFail($id));
    }

    public function listarDelOperador(IdentidadVerificada $identidad, array $filtros): LengthAwarePaginator
    {
        $consulta = $this->base()->whereHas('destino', function (Builder $destino) use ($identidad): void {
            $destino->where('operador_id', $identidad->identificador);
        });

        return $this->filtrar($consulta, $filtros)->paginate(20)->appends($filtros);
    }

    public function obtenerDelOperador(IdentidadVerificada $identidad, int $id): Atractivo
    {
        $atractivo = Atractivo::query()->findOrFail($id);
        abort_unless($atractivo->destino()->where('operador_id', $identidad->identificador)->exists(), 403);

        return $this->detalle($atractivo->load(['destino:id,nombre,estado', 'categorias:id,nombre']));
    }

    private function base(): Builder
    {
        return Atractivo::query()->with(['destino:id,nombre,estado', 'categorias:id,nombre']);
    }

    private function filtrar(Builder $consulta, array $filtros): Builder
    {
        if (! empty($filtros['destino_id'])) {
            $consulta->where('destino_id', $filtros['destino_id']);
        }
        if (! empty($filtros['categoria_id'])) {
            $consulta->whereHas('categorias', function (Builder $categoria) use ($filtros): void {
                $categoria->where('categorias_interes.id', $filtros['categoria_id']);
            });
        }
        if (isset($filtros['busqueda']) && $filtros['busqueda'] !== '') {
            $consulta->where(function (Builder $busqueda) use ($filtros): void {
                $termino = '%'.$filtros['busqueda'].'%';
                $busqueda->where('nombre', 'ilike', $termino)->orWhere('descripcion', 'ilike', $termino);
            });
        }
        foreach (['costo_min' => ['costo_entrada', '>='], 'costo_max' => ['costo_entrada', '<='],
            'duracion_min' => ['duracion_estimada_min', '>='], 'duracion_max' => ['duracion_estimada_min', '<=']] as $campo => [$columna, $operador]) {
            if (isset($filtros[$campo]) && $filtros[$campo] !== '') {
                $consulta->where($columna, $operador, $filtros[$campo]);
            }
        }

        return $consulta->orderBy('nombre')->orderBy('id');
    }

    private function detalle(Atractivo $atractivo): Atractivo
    {
        $atractivo->load('imagenes');
        $atractivo->setAttribute('horarios_api', $atractivo->horarios);

        return $atractivo;
    }
}
