<?php

namespace App\Modules\Itinerarios\Services;

use App\Auth\IdentidadVerificada;
use App\Services\ConsultaCatalogo;
use Illuminate\Support\Collection;

class CatalogoItinerarios
{
    public function __construct(private readonly ConsultaCatalogo $catalogo) {}

    /** Empresa a la que pertenece el destino si está activo; null si no está disponible. */
    public function empresaDelDestinoActivo(string $id, IdentidadVerificada $identidad): ?string
    {
        $fila = $this->catalogo->buscar('destino', ['ids' => [$id], 'activos' => 1], $identidad)
            ->first(fn (array $fila): bool => ($fila['estado'] ?? null) === 'activo');
        $organizacion = $fila['organizacion_id'] ?? null;

        if ($fila !== null && (! is_string($organizacion) || preg_match('/\A[1-9][0-9]{0,18}\z/D', $organizacion) !== 1)) {
            $this->catalogo->noDisponible();
        }

        return $organizacion;
    }

    public function atractivos(string $destino, IdentidadVerificada $identidad): Collection
    {
        return $this->catalogo->buscar('atractivo', ['destino_id' => $destino, 'activos' => 1], $identidad)
            ->filter(fn (array $fila): bool => $this->disponible($fila, $destino))
            ->map(fn (array $fila): array => [
                'id' => $fila['id'],
                'costo' => $this->precio($fila['costo_entrada'] ?? 0),
                'duracion' => max(0, (int) ($fila['duracion_estimada_min'] ?? 0)),
                'categorias' => $fila['categorias'] ?? [],
            ]);
    }

    public function entidad(string $tipo, string $id, string $destino, IdentidadVerificada $identidad): ?array
    {
        $fila = $this->catalogo->buscar($tipo, ['ids' => [$id], 'activos' => 1, 'destino_id' => $destino], $identidad)->get($id);

        if ($fila === null || ! $this->disponible($fila, $destino)) {
            return null;
        }

        return [
            'precio' => match ($tipo) {
                'atractivo' => $this->precio($fila['costo_entrada'] ?? 0),
                'actividad' => $this->precio($fila['costo'] ?? 0),
                default => null,
            },
            'horarios' => $fila['horarios'] ?? [],
            'horarios_configurados' => $tipo === 'actividad' && ($fila['horarios_configurados'] ?? false) === true,
        ];
    }

    private function disponible(array $fila, string $destino): bool
    {
        return ($fila['estado'] ?? null) === 'activo' && ($fila['destino_id'] ?? null) === $destino;
    }

    private function precio(mixed $precio): string
    {
        if (! is_numeric($precio) || $precio < 0 || $precio > 99999999.99) {
            $this->catalogo->noDisponible();
        }

        return number_format((float) $precio, 2, '.', '');
    }
}
