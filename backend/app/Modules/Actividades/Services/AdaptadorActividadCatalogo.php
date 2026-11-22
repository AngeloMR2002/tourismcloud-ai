<?php

namespace App\Modules\Actividades\Services;

use Illuminate\Support\Collection;
use InvalidArgumentException;
use stdClass;

final class AdaptadorActividadCatalogo
{
    public function convertir(array $datos): stdClass
    {
        if (
            ! isset($datos['id'], $datos['nombre'], $datos['destino_id']) ||
            ! is_array($datos['categorias'] ?? null) ||
            ! array_is_list($datos['categorias'])
        ) {
            throw new InvalidArgumentException(
                'La actividad recibida de Catalogo no es valida.'
            );
        }

        $categorias = new Collection;

        foreach ($datos['categorias'] as $categoria) {
            if (! is_array($categoria) || ! isset($categoria['id'])) {
                throw new InvalidArgumentException(
                    'Las categorias de la actividad no son validas.'
                );
            }

            $categorias->push((object) $categoria);
        }

        $datos['horarios'] = $datos['horarios'] ?? [];
        $datos['horarios_configurados'] = (bool) ($datos['horarios_configurados'] ?? false);
        $datos['categorias'] = $categorias;

        return (object) $datos;
    }
}
