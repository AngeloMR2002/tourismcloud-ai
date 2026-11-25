<?php

namespace App\Modules\Recomendaciones\Services;

use App\Modules\Preferencias\Services\PreferenciaService;
use App\Modules\Preferencias\Services\PreferenciasRemotas;
use App\Services\CatalogoRemoto;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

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
        $recomendaciones = ['atractivos' => collect(), 'actividades' => collect()];

        if ($ids !== [] || $presupuesto !== null) {
            $atractivos = $this->candidatos('atractivo');
            $actividades = $this->candidatos('actividad');
            $resultado = $this->consultarRanking([
                'categorias' => $ids,
                'presupuesto' => $presupuesto,
                'atractivos' => $this->preparar($atractivos, 'costo_entrada'),
                'actividades' => $this->preparar($actividades, 'costo'),
            ]);

            $recomendaciones = [
                'atractivos' => $this->hidratar($resultado['atractivos'] ?? null, $atractivos),
                'actividades' => $this->hidratar($resultado['actividades'] ?? null, $actividades),
            ];
        }

        return [
            'recomendacionesAtractivos' => $recomendaciones['atractivos'],
            'recomendacionesActividades' => $recomendaciones['actividades'],
            'tienePreferencias' => $preferencia !== null,
            'categoriasPreferidas' => $preferencia?->categorias->pluck('nombre')->values() ?? collect(),
        ];
    }

    private function candidatos(string $tipo): Collection
    {
        return $this->catalogo->todos($tipo, ['activos' => 1])
            ->filter(fn ($item): bool => $item->destino?->estado === 'activo')
            ->keyBy('id');
    }

    private function preparar(Collection $candidatos, string $costo): array
    {
        return $candidatos->map(fn ($item): array => [
            'id' => (string) $item->id,
            'nombre' => $item->nombre,
            'costo' => (float) $item->$costo,
            'categorias' => $item->categorias->map(fn ($categoria): array => [
                'id' => (string) $categoria->id,
                'nombre' => $categoria->nombre,
            ])->values()->all(),
        ])->values()->all();
    }

    private function consultarRanking(array $datos): array
    {
        $url = config('services.ai.url');
        abort_unless(is_string($url) && $url !== '', 503, 'El servicio de IA no está configurado.');

        try {
            $respuesta = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(15)
                ->post(rtrim($url, '/').'/api/ia/recomendaciones', $datos);
        } catch (ConnectionException) {
            abort(503, 'El servicio de IA no está disponible.');
        }

        $resultado = $respuesta->json('data');
        abort_unless($respuesta->successful() && is_array($resultado), 503, 'No se pudo consultar el servicio de IA.');

        return $resultado;
    }

    private function hidratar(mixed $filas, Collection $candidatos): Collection
    {
        abort_unless(is_array($filas) && array_is_list($filas), 503, 'La respuesta de recomendaciones no es válida.');

        return collect($filas)->map(function (mixed $fila) use ($candidatos): array {
            abort_unless(is_array($fila)
                && is_string($fila['id'] ?? null)
                && $candidatos->has($fila['id'])
                && is_array($fila['intereses'] ?? null)
                && is_bool($fila['dentroPresupuesto'] ?? null), 503, 'La respuesta de recomendaciones no es válida.');

            return [
                'item' => $candidatos->get($fila['id']),
                'intereses' => $fila['intereses'],
                'dentroPresupuesto' => $fila['dentroPresupuesto'],
            ];
        });
    }
}
