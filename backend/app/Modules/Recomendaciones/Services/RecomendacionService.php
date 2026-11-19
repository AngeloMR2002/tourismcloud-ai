<?php

namespace App\Modules\Recomendaciones\Services;

use App\Modules\Preferencias\Services\PreferenciaService;
use App\Modules\Preferencias\Services\PreferenciasRemotas;
use App\Services\CatalogoRemoto;
use Illuminate\Support\Collection;

class RecomendacionService
{
    public function __construct(
        private readonly CatalogoRemoto $catalogo,
        private readonly PreferenciaService $preferencias,
        private readonly PreferenciasRemotas $preferenciasRemotas,
    ) {}

    public function paraTurista(int $turistaId): array
    {
        $origen = config('itinerary.preferencias_remotas') ? $this->preferenciasRemotas : $this->preferencias;
        $preferencia = $origen->obtenerDelTurista($turistaId);
        $ids = $preferencia?->categorias->pluck('id')->map(fn ($id) => (string) $id)->all() ?? [];
        $presupuesto = $preferencia?->presupuesto_max === null ? null : (float) $preferencia->presupuesto_max;
        $limite = $preferencia === null ? 3 : 6;

        return [
            'recomendacionesAtractivos' => $this->rankear('atractivo', 'costo_entrada', $ids, $presupuesto, $limite),
            'recomendacionesActividades' => $this->rankear('actividad', 'costo', $ids, $presupuesto, $limite),
            'tienePreferencias' => $preferencia !== null, 'categoriasPreferidas' => $preferencia?->categorias->pluck('nombre')->values() ?? collect(),
        ];
    }

    private function rankear(string $tipo, string $costo, array $ids, ?float $presupuesto, int $limite): Collection
    {
        if ($ids === [] && $presupuesto === null) {
            return collect();
        }

        return $this->catalogo->todos($tipo, ['activos' => 1])->filter(fn ($item) => $item->destino?->estado === 'activo')
            ->map(function ($item) use ($costo, $ids, $presupuesto): array {
                $intereses = $item->categorias->filter(fn ($categoria) => in_array((string) $categoria->id, $ids, true))->pluck('nombre')->values()->all();

                return ['item' => $item, 'intereses' => $intereses, 'dentroPresupuesto' => $presupuesto !== null && (float) $item->$costo <= $presupuesto];
            })->filter(fn ($fila) => count($fila['intereses']) > 0 || $fila['dentroPresupuesto'])
            ->sortBy(fn ($fila) => [-count($fila['intereses']), $fila['dentroPresupuesto'] ? 0 : 1, $fila['item']->nombre, (int) $fila['item']->id])->take($limite)->values();
    }
}
