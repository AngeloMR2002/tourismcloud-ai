<?php

namespace App\Modules\Preferencias\Resources;

use App\Modules\Preferencias\Models\PreferenciaTurista;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PreferenciaTurista */
class PreferenciaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'turista_id' => (string) $this->turista_id,
            'presupuesto_max' => $this->presupuesto_max,
            'dias_disponibles' => $this->dias_disponibles,
            'hora_inicio_preferida' => $this->hora_inicio_preferida === null ? null : substr($this->hora_inicio_preferida, 0, 5),
            'hora_fin_preferida' => $this->hora_fin_preferida === null ? null : substr($this->hora_fin_preferida, 0, 5),
            /** @var list<array{id: string, nombre: string}> Categorías de interés, resueltas desde el catálogo. */
            'categorias' => $this->categorias,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
