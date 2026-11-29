<?php

namespace App\Modules\Atractivos\Resources;

use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Atractivos\Models\CategoriaInteres;
use App\Modules\Atractivos\Models\Imagen;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin Atractivo */
class AtractivoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'destino_id' => (string) $this->destino_id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'costo_entrada' => $this->costo_entrada,
            'duracion_estimada_min' => $this->duracion_estimada_min,
            'latitud' => $this->latitud,
            'longitud' => $this->longitud,
            'estado' => $this->estado,
            'imagen_portada' => $this->imagen_portada,
            'portada_url' => $this->imagen_portada ? $this->urlPublica($this->imagen_portada) : null,
            'destino' => $this->whenLoaded('destino', fn () => [
                'id' => (string) $this->destino->id, 'nombre' => $this->destino->nombre, 'estado' => $this->destino->estado,
            ]),
            'categorias' => $this->whenLoaded('categorias', fn () => $this->categorias->map(fn (CategoriaInteres $categoria) => [
                'id' => (string) $categoria->id, 'nombre' => $categoria->nombre,
            ])->values()),
            'imagenes' => $this->whenLoaded('imagenes', fn () => $this->imagenes->map(fn (Imagen $imagen) => [
                'id' => (string) $imagen->id, 'url' => $this->urlPublica($imagen->url),
                'orden' => $imagen->orden, 'alt_text' => $imagen->alt_text,
            ])->values()),
            /** @var array<string, array{abre: string|null, cierra: string|null}|null> Horario por día de la semana (null si no abre). */
            'horarios' => $this->when(array_key_exists('horarios_api', $this->resource->getAttributes()), fn () => (object) $this->horarios_api),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    private function urlPublica(string $ruta): string
    {
        /** @var FilesystemAdapter $disco */
        $disco = Storage::disk('public');

        return $disco->url($ruta);
    }
}
