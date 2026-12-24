<?php

namespace App\Modules\Itinerarios\Resources;

use App\Modules\Itinerarios\Models\ItinerarioItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ItinerarioItem */
class ItinerarioItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'itinerario_dia_id' => (string) $this->itinerario_dia_id,
            'entidad_tipo' => $this->entidad_tipo,
            'entidad_id' => (string) $this->entidad_id,
            'hora_inicio' => substr($this->hora_inicio, 0, 5),
            'hora_fin' => substr($this->hora_fin, 0, 5),
            'orden' => $this->orden,
            'costo_estimado' => $this->costo_estimado,
        ];
    }
}
