<?php

namespace App\Modules\Establecimientos\Resources;

use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Atractivos\Models\CategoriaInteres;
use App\Modules\Atractivos\Models\Imagen;
use App\Modules\Establecimientos\Models\Establecimiento;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** @mixin Establecimiento */
class EstablecimientoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'destino_id' => (string) $this->destino_id,
            'proveedor_id' => $this->when($request->attributes->has(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD),
                fn () => $this->proveedor_id === null ? null : (string) $this->proveedor_id),
            'tipo' => $this->tipo,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'direccion' => $this->direccion,
            'latitud' => $this->latitud,
            'longitud' => $this->longitud,
            'rango_precio' => $this->rango_precio,
            'estado' => $this->estado,
            'imagen_portada' => $this->imagen_portada,
            'portada_url' => $this->imagen_portada ? $this->urlPublica($this->imagen_portada) : null,
            'destino' => $this->whenLoaded('destino', fn () => [
                'id' => (string) $this->destino->id, 'nombre' => $this->destino->nombre, 'estado' => $this->destino->estado,
            ]),
            'categorias' => $this->whenLoaded('categorias', fn () => $this->categorias->map(fn (CategoriaInteres $categoria): array => [
                'id' => (string) $categoria->id, 'nombre' => $categoria->nombre,
            ])->values()),
            'imagenes' => $this->whenLoaded('imagenes', fn () => $this->imagenes->map(fn (Imagen $imagen): array => [
                'id' => (string) $imagen->id, 'url' => $this->urlPublica($imagen->url), 'orden' => $imagen->orden, 'alt_text' => $imagen->alt_text,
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
