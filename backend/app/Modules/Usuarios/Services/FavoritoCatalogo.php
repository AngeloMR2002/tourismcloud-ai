<?php

namespace App\Modules\Usuarios\Services;

use App\Services\CatalogoRemoto;
use App\Services\RecursoCatalogo;
use Illuminate\Support\Collection;

class FavoritoCatalogo
{
    public const TIPOS = ['atractivo', 'actividad', 'ruta', 'establecimiento'];

    public function __construct(private readonly CatalogoRemoto $catalogo) {}

    public function recursos(string $tipo, iterable $ids): Collection
    {
        abort_unless(in_array($tipo, self::TIPOS, true), 404);

        return $this->catalogo->porIds($tipo, $ids, ['visibles' => 1]);
    }

    public function obtener(string $tipo, int $id): RecursoCatalogo
    {
        $recurso = $this->recursos($tipo, [$id])->get($id);
        abort_unless($recurso !== null, 404);

        return $recurso;
    }
}
