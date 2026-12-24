<?php

namespace App\Modules\Preferencias\Services;

use App\Modules\Usuarios\Models\Usuario;
use App\Services\ClienteItinerary;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class PreferenciasRemotas
{
    private const ADMIN = '/api/admin/preferencias';

    private const MIA = '/api/turista/preferencias/mia';

    public function __construct(private readonly ClienteItinerary $cliente) {}

    public function listar(): Collection
    {
        return $this->hidratar($this->enviar('GET', self::ADMIN));
    }

    public function obtener(int $id): Fluent
    {
        return $this->hidratar([$this->enviar('GET', self::ADMIN.'/'.$id)])->first();
    }

    public function obtenerDelTurista(int $turistaId): ?Fluent
    {
        abort_unless((int) $this->cliente->usuario()->getAuthIdentifier() === $turistaId, 403);
        $datos = $this->enviar('GET', self::MIA);

        return $datos === null ? null : $this->hidratar([$datos])->first();
    }

    public function obtenerDelTuristaPorId(int $turistaId, int $preferenciaId): ?Fluent
    {
        $preferencia = $this->obtenerDelTurista($turistaId);

        return $preferencia?->id === (string) $preferenciaId ? $preferencia : null;
    }

    public function crear(array $datos): void
    {
        if ($this->cliente->usuario()->isTurista()) {
            $this->enviar('PUT', self::MIA, $datos);

            return;
        }

        $this->enviar('POST', self::ADMIN, $datos);
    }

    public function actualizar(int $id, array $datos): void
    {
        $ruta = $this->cliente->usuario()->isTurista() ? self::MIA : self::ADMIN.'/'.$id;
        $this->enviar('PUT', $ruta, $datos);
    }

    public function eliminar(int $id): bool
    {
        $this->enviar('DELETE', self::ADMIN.'/'.$id);

        return true;
    }

    public function resumenRecientes(): array
    {
        $datos = $this->enviar('GET', '/api/proveedor/preferencias/recientes');

        return [
            'total' => $datos['total'],
            'presupuestos' => collect($datos['presupuestos']),
            'duraciones' => collect($datos['duraciones'])->pluck('cantidad', 'dias'),
            'categorias' => collect($datos['categorias']),
        ];
    }

    private function hidratar(array $filas): Collection
    {
        $usuarios = Usuario::query()->whereIn('id', array_column($filas, 'turista_id'))->get()->keyBy('id');

        return collect($filas)->map(fn (array $fila) => new Fluent(array_replace($fila, [
            'turista' => $usuarios->get($fila['turista_id']),
            'categorias' => collect($fila['categorias'])->map(fn (array $categoria) => new Fluent($categoria)),
            'created_at' => isset($fila['created_at']) ? Carbon::parse($fila['created_at']) : null,
        ])));
    }

    private function enviar(string $metodo, string $ruta, ?array $datos = null): ?array
    {
        try {
            return $this->cliente->enviar($metodo, $ruta, $datos)['data'] ?? null;
        } catch (ConflictHttpException $error) {
            throw ValidationException::withMessages(['turista_id' => __('travel_preferences.tourist_has_preference')]);
        }
    }
}
