<?php

namespace App\Modules\Valoraciones\Resources;

use App\Modules\Valoraciones\Models\Valoracion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Valoracion */
class ValoracionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id, 'usuario_id' => (string) $this->usuario_id,
            'valorable_type' => $this->valorable_type, 'valorable_id' => (string) $this->valorable_id,
            'puntuacion' => $this->puntuacion, 'comentario' => $this->comentario,
            'visita_verificada' => $this->visita_verificada,
            'created_at' => $this->created_at?->toISOString(), 'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
