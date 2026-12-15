<?php

namespace App\Modules\Itinerarios\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Itinerarios\Models\ItinerarioItem;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ConsultaItinerarios
{
    public function listar(IdentidadVerificada $identidad, array $filtros): LengthAwarePaginator
    {
        $termino = trim($filtros['buscar'] ?? '');

        return $this->propios($identidad)
            ->when($termino !== '', fn (Builder $query) => $query->where(
                fn (Builder $busqueda) => $busqueda->where('nombre', 'ilike', '%'.$termino.'%')
                    ->orWhere('descripcion', 'ilike', '%'.$termino.'%'),
            ))
            ->when(isset($filtros['destino_id']), fn (Builder $query) => $query->where('destino_id', $filtros['destino_id']))
            ->latest()->orderByDesc('id')->paginate(9)->appends($filtros);
    }

    public function propio(string $id, IdentidadVerificada $identidad): Itinerario
    {
        abort_if(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false, 404);

        // El itinerario de otro turista responde igual que uno inexistente: no se revela que existe.
        return Itinerario::query()->where('turista_id', $identidad->identificador)->findOrFail($id);
    }

    public function detalle(Itinerario $itinerario): Itinerario
    {
        $itinerario->load('diasItinerario.items');
        $total = $itinerario->diasItinerario->flatMap->items
            ->reduce(fn (BigDecimal $total, ItinerarioItem $item): BigDecimal => $total->plus($item->costo_estimado), BigDecimal::of('0.00'));

        return $itinerario->setAttribute('costo_total_estimado', (string) $total);
    }

    public function agenda(IdentidadVerificada $identidad): array
    {
        // La agenda incluye los viajes enviados a la agencia: siguen programados aunque ya no se puedan editar.
        $consulta = $this->propios($identidad)->whereIn('estado', [...Itinerario::ESTADOS_EDITABLES, Itinerario::CONFIRMADO]);
        $grupos = (clone $consulta)->selectRaw('estado, COUNT(*) AS cantidad, SUM(presupuesto_total) AS presupuesto')
            ->groupBy('estado')->toBase()->get();
        $total = $grupos->reduce(
            fn (BigDecimal $total, object $grupo): BigDecimal => $total->plus((string) ($grupo->presupuesto ?? 0)),
            BigDecimal::of('0.00'),
        );

        return [
            'itinerarios' => $consulta->with('diasItinerario')->latest()->orderByDesc('id')->paginate(10),
            'total_programados' => (int) $grupos->sum('cantidad'),
            'presupuesto_referencial' => (string) $total,
            'resumen_estados' => (object) $grupos->mapWithKeys(fn ($grupo): array => [$grupo->estado => (int) $grupo->cantidad])->all(),
        ];
    }

    public function resumen(IdentidadVerificada $identidad): array
    {
        $consulta = in_array($identidad->rol, ['administrador', 'administrador_plataforma'], true)
            ? Itinerario::query()->when($identidad->organizacion, fn (Builder $empresa, string $organizacion) => $empresa->where('organizacion_id', $organizacion))
            : $this->propios($identidad);

        return [
            'total_itinerarios' => (clone $consulta)->count(),
            'itinerarios_recientes' => $consulta->latest()->orderByDesc('id')->limit(5)->get(),
        ];
    }

    public function opciones(IdentidadVerificada $identidad, string $destino): Collection
    {
        return $this->editables($identidad)->where('destino_id', $destino)
            ->with('diasItinerario')->latest()->orderByDesc('id')->get();
    }

    private function editables(IdentidadVerificada $identidad): Builder
    {
        return $this->propios($identidad)->whereIn('estado', Itinerario::ESTADOS_EDITABLES);
    }

    private function propios(IdentidadVerificada $identidad): Builder
    {
        return Itinerario::query()->where('turista_id', $identidad->identificador);
    }
}
