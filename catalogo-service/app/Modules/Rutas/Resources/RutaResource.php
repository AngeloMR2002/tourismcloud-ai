<?php

namespace App\Modules\Rutas\Resources;

use App\Modules\Rutas\Models\Ruta;
use App\Modules\Rutas\Models\RutaParada;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Ruta */
class RutaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'destino_id' => (string) $this->destino_id,
            'nombre' => $this->nombre, 'descripcion' => $this->descripcion,
            'distancia_km' => $this->distancia_km,
            'duracion_estimada_min' => $this->duracion_estimada_min === null ? null : (int) $this->duracion_estimada_min,
            'estado' => $this->estado,
            'imagen_portada' => $this->imagen_portada, 'portada_url' => $this->portada_url,
            'costo_entradas_referencial' => $this->costo_entradas_referencial,
            'paradas_count' => (int) $this->paradas_count,
            'destino' => $this->whenLoaded('destino', fn () => [
                'id' => (string) $this->destino->id, 'nombre' => $this->destino->nombre, 'estado' => $this->destino->estado,
            ]),
            'paradas' => $this->whenLoaded('paradas', fn () => $this->paradas->map(fn (RutaParada $parada): array => [
                'id' => (string) $parada->id, 'atractivo_id' => (string) $parada->atractivo_id, 'orden' => (int) $parada->orden,
                'atractivo' => $parada->atractivo === null ? null : [
                    'id' => (string) $parada->atractivo->id, 'nombre' => $parada->atractivo->nombre,
                    'descripcion' => $parada->atractivo->descripcion, 'estado' => $parada->atractivo->estado,
                    'costo_entrada' => (string) $parada->atractivo->costo_entrada,
                    'duracion_estimada_min' => $parada->atractivo->duracion_estimada_min === null ? null : (int) $parada->atractivo->duracion_estimada_min,
                    'latitud' => $parada->atractivo->latitud, 'longitud' => $parada->atractivo->longitud,
                ],
            ])->values()),
            'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
