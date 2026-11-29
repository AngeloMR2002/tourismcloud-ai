<?php

namespace App\Modules\Destinos\Resources;

use App\Modules\Destinos\Models\Destino;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Destino */
class DestinoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organizacion_id' => $this->organizacion_id,
            'operador_id' => $this->operador_id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'pais' => $this->pais,
            'region' => $this->region,
            'ciudad' => $this->ciudad,
            'latitud' => $this->latitud,
            'longitud' => $this->longitud,
            'estado' => $this->estado,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
