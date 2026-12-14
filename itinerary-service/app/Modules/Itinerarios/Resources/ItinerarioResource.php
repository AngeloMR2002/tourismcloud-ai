<?php

namespace App\Modules\Itinerarios\Resources;

use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Itinerarios\Models\ItinerarioDia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Itinerario */
class ItinerarioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'turista_id' => (string) $this->turista_id,
            'organizacion_id' => (string) $this->organizacion_id,
            'destino_id' => (string) $this->destino_id,
            'preferencia_id' => $this->preferencia_id === null ? null : (string) $this->preferencia_id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'presupuesto_total' => $this->presupuesto_total,
            'dias' => $this->dias,
            'estado' => $this->estado,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'dias_itinerario' => $this->whenLoaded('diasItinerario', fn () => $this->diasItinerario->map(
                fn (ItinerarioDia $dia): array => [
                    'id' => (string) $dia->id,
                    'numero_dia' => $dia->numero_dia,
                    'fecha' => $dia->fecha?->toDateString(),
                    ...($dia->relationLoaded('items') ? ['items' => ItinerarioItemResource::collection($dia->items)] : []),
                ],
            )),
            'costo_total_estimado' => $this->whenHas('costo_total_estimado', fn () => (string) $this->costo_total_estimado),
        ];
    }
}
