<?php

namespace App\Modules\Actividades\Services;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use InvalidArgumentException;

final class AdaptadorPaginacionCatalogo
{
    public function convertir(
        array $respuesta,
        string $ruta,
        array $filtros = []
    ): LengthAwarePaginator {
        $registros = $respuesta['data'] ?? null;
        $total = $respuesta['total'] ?? null;
        $porPagina = $respuesta['per_page'] ?? null;
        $pagina = $respuesta['current_page'] ?? null;

        if (
            ! is_array($registros) ||
            ! array_is_list($registros) ||
            ! $this->enteroValido($total, true) ||
            ! $this->enteroValido($porPagina, false) ||
            ! $this->enteroValido($pagina, false)
        ) {
            throw new InvalidArgumentException(
                'La paginacion recibida de Catalogo no es valida.'
            );
        }

        $actividades = new Collection();

        foreach ($registros as $registro) {
            if (
                ! is_array($registro) ||
                ! isset($registro['id'], $registro['nombre']) ||
                ! is_array($registro['destino'] ?? null) ||
                ! isset($registro['destino']['nombre'])
            ) {
                throw new InvalidArgumentException(
                    'Una actividad recibida de Catalogo no es valida.'
                );
            }

            $registro['destino'] = (object) $registro['destino'];
            $actividades->push((object) $registro);
        }

        return new LengthAwarePaginator(
            $actividades,
            (int) $total,
            (int) $porPagina,
            (int) $pagina,
            [
                'path' => $ruta,
                'query' => array_diff_key($filtros, ['page' => true]),
            ]
        );
    }

    private function enteroValido(mixed $valor, bool $permiteCero): bool
    {
        if (
            ! is_int($valor) &&
            ! (is_string($valor) && preg_match('/\A[0-9]+\z/D', $valor) === 1)
        ) {
            return false;
        }

        $numero = filter_var(
            $valor,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => $permiteCero ? 0 : 1]]
        );

        return $numero !== false;
    }
}
