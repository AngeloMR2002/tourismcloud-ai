<?php

namespace App\Modules\GeneracionItinerarios\Services;

final class RecomendadorService
{
    /**
     * @param  list<int|string>|null  $categoriasInteres  Null usa las preferencias guardadas.
     * @return list<array<string, mixed>>
     */
    public function seleccionar(array $contexto, ?array $categoriasInteres = null): array
    {
        $destinoId = (string) $contexto['destino']['id'];
        $categoriasInteres ??= array_column($contexto['preferencias']['categorias'] ?? [], 'id');
        $categoriasInteres = array_unique(array_map('strval', $categoriasInteres));
        $candidatos = [];

        foreach (['atractivos' => 'atractivo', 'actividades' => 'actividad', 'establecimientos' => 'establecimiento'] as $grupo => $tipo) {
            foreach ($contexto[$grupo] as $lugar) {
                if ((string) $lugar['destino_id'] !== $destinoId || $lugar['estado'] !== 'activo') {
                    continue;
                }

                $categorias = array_map('strval', array_column($lugar['categorias'] ?? [], 'id'));
                $coincidencias = count(array_intersect($categoriasInteres, $categorias));
                $candidatos[] = array_merge($lugar, [
                    'entidad_tipo' => $tipo,
                    'entidad_id' => (string) $lugar['id'],
                    'coincidencias_categorias' => $coincidencias,
                ]);
            }
        }

        usort($candidatos, static fn (array $a, array $b): int => ($b['coincidencias_categorias'] <=> $a['coincidencias_categorias'])
            ?: strcmp($a['entidad_tipo'], $b['entidad_tipo'])
            ?: strcmp($a['entidad_id'], $b['entidad_id']));

        return $candidatos;
    }
}
