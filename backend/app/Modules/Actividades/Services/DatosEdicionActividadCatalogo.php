<?php

namespace App\Modules\Actividades\Services;

use Illuminate\Http\Request;
use InvalidArgumentException;

final class DatosEdicionActividadCatalogo
{
    public function __construct(
        private readonly ClienteCatalogoActividades $cliente,
        private readonly AdaptadorActividadCatalogo $adaptador,
    ) {}

    public function obtener(Request $request, string $id): array
    {
        $actividad = $this->adaptador->convertir(
            $this->cliente->obtener($request, $id)
        );

        $destinos = collect($this->cliente->destinos($request))
            ->filter(static function (array $destino) use ($actividad): bool {
                return ($destino['estado'] ?? null) === 'activo'
                    || (string) ($destino['id'] ?? '') === (string) $actividad->destino_id;
            })
            ->map(static fn (array $destino): object => (object) $destino)
            ->values();

        if (! $destinos->contains(
            static fn (object $destino): bool =>
                (string) $destino->id === (string) $actividad->destino_id
        )) {
            throw new InvalidArgumentException(
                'El destino de la actividad no está disponible en Catálogo.'
            );
        }

        $categorias = collect($this->cliente->categorias($request))
            ->map(static fn (array $categoria): object => (object) $categoria)
            ->values();

        return compact('actividad', 'destinos', 'categorias');
    }
}