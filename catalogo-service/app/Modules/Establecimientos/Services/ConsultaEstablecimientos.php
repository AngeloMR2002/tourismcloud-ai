<?php

namespace App\Modules\Establecimientos\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Atractivos\Models\CategoriaInteres;
use App\Modules\Destinos\Models\Destino;
use App\Modules\Establecimientos\Models\Establecimiento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ConsultaEstablecimientos
{
    public function listarPublicos(array $filtros): LengthAwarePaginator
    {
        return $this->filtrar($this->base()->where('estado', 'activo'), $filtros)
            ->paginate($filtros['por_pagina'] ?? 15)->appends($filtros);
    }

    public function obtenerPublico(string $id): Establecimiento
    {
        $this->validarId($id);

        return $this->detalle($this->base()->where('estado', 'activo')->findOrFail($id));
    }

    public function listarDelProveedor(IdentidadVerificada $identidad, array $filtros): LengthAwarePaginator
    {
        return $this->filtrar($this->base()->where('proveedor_id', $identidad->identificador), $filtros)
            ->paginate(20)->appends($filtros);
    }

    public function obtenerDelProveedor(IdentidadVerificada $identidad, string $id): Establecimiento
    {
        $this->validarId($id);
        $establecimiento = Establecimiento::query()->findOrFail($id);
        abort_unless((string) $establecimiento->proveedor_id === $identidad->identificador, 403);

        return $this->detalle($establecimiento->load(['destino:id,nombre,estado', 'categorias:id,nombre']));
    }

    public function opciones(): array
    {
        return [
            'destinos' => Destino::query()->orderBy('nombre')->orderBy('id')->get(['id', 'nombre', 'estado'])
                ->map(fn (Destino $destino): array => ['id' => (string) $destino->id, 'nombre' => $destino->nombre, 'estado' => $destino->estado])->values(),
            'categorias' => CategoriaInteres::query()->orderBy('nombre')->orderBy('id')->get(['id', 'nombre'])
                ->map(fn (CategoriaInteres $categoria): array => ['id' => (string) $categoria->id, 'nombre' => $categoria->nombre])->values(),
        ];
    }

    private function base(): Builder
    {
        return Establecimiento::query()->with(['destino:id,nombre,estado', 'categorias:id,nombre']);
    }

    private function filtrar(Builder $consulta, array $filtros): Builder
    {
        foreach (['destino_id', 'tipo', 'rango_precio'] as $campo) {
            if (isset($filtros[$campo]) && $filtros[$campo] !== '') {
                $consulta->where($campo, $filtros[$campo]);
            }
        }
        if (! empty($filtros['categoria_id'])) {
            $consulta->whereHas('categorias', function (Builder $categoria) use ($filtros): void {
                $categoria->where('categorias_interes.id', $filtros['categoria_id']);
            });
        }
        if (isset($filtros['busqueda']) && $filtros['busqueda'] !== '') {
            $consulta->where(function (Builder $busqueda) use ($filtros): void {
                $termino = '%'.$filtros['busqueda'].'%';
                $busqueda->where('nombre', 'ilike', $termino)->orWhere('descripcion', 'ilike', $termino)->orWhere('direccion', 'ilike', $termino);
            });
        }

        return $consulta->orderBy('nombre')->orderBy('id');
    }

    private function detalle(Establecimiento $establecimiento): Establecimiento
    {
        $establecimiento->load('imagenes');
        $establecimiento->setAttribute('horarios_api', $establecimiento->horarios);

        return $establecimiento;
    }

    private function validarId(string $id): void
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,18}\z/D', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0), 404);
    }
}
