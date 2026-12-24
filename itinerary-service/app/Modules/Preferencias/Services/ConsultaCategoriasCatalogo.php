<?php

namespace App\Modules\Preferencias\Services;

use App\Auth\IdentidadVerificada;
use App\Services\ConsultaCatalogo;
use Illuminate\Support\Collection;

class ConsultaCategoriasCatalogo
{
    public function __construct(private readonly ConsultaCatalogo $catalogo) {}

    public function porIds(iterable $ids, IdentidadVerificada $identidad): Collection
    {
        $categorias = collect();

        foreach (collect($ids)->map(fn ($id) => (string) $id)->unique()->values()->chunk(100) as $grupo) {
            foreach ($this->catalogo->buscar('categoria', ['ids' => $grupo->values()->all()], $identidad) as $fila) {
                $categorias->put($fila['id'], ['id' => $fila['id'], 'nombre' => $fila['nombre']]);
            }
        }

        return $categorias;
    }
}
