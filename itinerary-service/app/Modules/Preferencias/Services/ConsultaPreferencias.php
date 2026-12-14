<?php

namespace App\Modules\Preferencias\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Preferencias\Models\PreferenciaTurista;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ConsultaPreferencias
{
    public function __construct(private readonly ConsultaCategoriasCatalogo $catalogo) {}

    public function hidratar(Collection $preferencias, IdentidadVerificada $identidad): Collection
    {
        if ($preferencias->isEmpty()) {
            return $preferencias;
        }

        $pivotes = DB::table('preferencia_categoria')
            ->whereIn('preferencia_id', $preferencias->modelKeys())
            ->orderBy('categoria_id')
            ->get();

        $categorias = $this->catalogo->porIds($pivotes->pluck('categoria_id'), $identidad);
        $porPreferencia = $pivotes->groupBy('preferencia_id');

        foreach ($preferencias as $preferencia) {
            $ids = $porPreferencia->get($preferencia->id, collect())->pluck('categoria_id');
            $preferencia->setRelation('categorias', $ids->map(fn ($id) => $categorias->get($id))->filter()->values());
        }

        return $preferencias;
    }

    public function recientes(IdentidadVerificada $identidad): array
    {
        $preferencias = $this->hidratar(
            PreferenciaTurista::query()->deEmpresa($identidad->organizacion)->latest('created_at')->orderByDesc('id')->limit(10)->get(),
            $identidad,
        );

        return [
            'total' => $preferencias->count(),
            'presupuestos' => $preferencias->map(fn (PreferenciaTurista $preferencia) => [
                'max' => $preferencia->presupuesto_max,
                'fecha' => $preferencia->created_at->toISOString(),
            ])->values(),
            'duraciones' => $preferencias->groupBy('dias_disponibles')->sortKeys()
                ->map(fn (Collection $grupo) => [
                    'dias' => $grupo->first()->dias_disponibles,
                    'cantidad' => $grupo->count(),
                ])->values(),
            'categorias' => $preferencias->flatMap(fn (PreferenciaTurista $preferencia) => $preferencia->categorias)
                ->groupBy('id')
                ->map(fn (Collection $grupo) => ['nombre' => $grupo->first()['nombre'], 'cantidad' => $grupo->count()])
                ->sortByDesc('cantidad')->values(),
        ];
    }
}
