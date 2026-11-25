<?php

namespace App\Modules\Recomendaciones\Services;

use Illuminate\Support\Collection;

final class RecomendacionService
{
    public function rankear(array $candidatos, array $categorias, ?float $presupuesto): Collection
    {
        if ($categorias === [] && $presupuesto === null) {
            return collect();
        }

        return collect($candidatos)->map(function (array $item) use ($categorias, $presupuesto): array {
            $intereses = collect($item['categorias'])
                ->filter(fn (array $categoria): bool => in_array($categoria['id'], $categorias, true))
                ->pluck('nombre')->values()->all();

            return [
                'id' => $item['id'],
                'nombre' => $item['nombre'],
                'intereses' => $intereses,
                'dentroPresupuesto' => $presupuesto !== null && (float) $item['costo'] <= $presupuesto,
            ];
        })->filter(fn (array $fila): bool => $fila['intereses'] !== [] || $fila['dentroPresupuesto'])
            ->sortBy(fn (array $fila): array => [-count($fila['intereses']), $fila['dentroPresupuesto'] ? 0 : 1, $fila['nombre'], (int) $fila['id']])
            ->take(6)->values()
            ->map(fn (array $fila): array => [
                'id' => $fila['id'],
                'intereses' => $fila['intereses'],
                'dentroPresupuesto' => $fila['dentroPresupuesto'],
            ]);
    }
}
