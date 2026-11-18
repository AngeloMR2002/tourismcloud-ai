<?php

namespace App\Modules\Preferencias\Services;

use App\Modules\Preferencias\Models\PreferenciaTurista;
use App\Services\CatalogoRemoto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PreferenciaService
{
    public function __construct(private readonly CatalogoRemoto $catalogo) {}

    public function listar(): Collection
    {
        return $this->hidratar(PreferenciaTurista::with('turista')->get());
    }

    public function obtener(int $id): ?PreferenciaTurista
    {
        return $this->hidratar(PreferenciaTurista::with('turista')->whereKey($id)->get())->first();
    }

    public function obtenerDelTurista(int $turistaId): ?PreferenciaTurista
    {
        return $this->hidratar(PreferenciaTurista::with('turista')->where('turista_id', $turistaId)->get())->first();
    }

    public function obtenerDelTuristaPorId(int $turistaId, int $preferenciaId): ?PreferenciaTurista
    {
        return $this->hidratar(PreferenciaTurista::with('turista')->whereKey($preferenciaId)->where('turista_id', $turistaId)->get())->first();
    }

    public function crear(array $datos): PreferenciaTurista
    {
        $categorias = $this->validarCategorias($datos['categorias'] ?? []);
        unset($datos['categorias']);
        $preferencia = DB::transaction(function () use ($datos, $categorias) {
            $preferencia = PreferenciaTurista::updateOrCreate(['turista_id' => $datos['turista_id']], $datos);
            $this->guardarCategorias($preferencia, $categorias);

            return $preferencia;
        });

        return $this->obtener($preferencia->id);
    }

    public function actualizar(int $id, array $datos): ?PreferenciaTurista
    {
        $categorias = $this->validarCategorias($datos['categorias'] ?? []);
        unset($datos['categorias']);
        $existe = DB::transaction(function () use ($id, $datos, $categorias): bool {
            $preferencia = PreferenciaTurista::query()->lockForUpdate()->find($id);
            if ($preferencia === null) {
                return false;
            }
            $preferencia->update($datos);
            $this->guardarCategorias($preferencia, $categorias);

            return true;
        });

        return $existe ? $this->obtener($id) : null;
    }

    public function eliminar(int $id): bool
    {
        return (bool) PreferenciaTurista::whereKey($id)->delete();
    }

    public function obtenerRecientes(int $limite = 10): Collection
    {
        return $this->hidratar(PreferenciaTurista::latest('created_at')->limit($limite)->get());
    }

    public function resumenRecientes(int $limite = 10): array
    {
        $preferencias = $this->obtenerRecientes($limite);

        return ['preferencias' => $preferencias, 'presupuestos' => $preferencias->map(fn ($p) => ['max' => $p->presupuesto_max, 'fecha' => $p->created_at]),
            'duraciones' => $preferencias->groupBy('dias_disponibles')->map(fn ($g) => $g->count())->sortKeys(),
            'categorias' => $preferencias->flatMap(fn ($p) => $p->categorias)->groupBy('id')->map(fn ($g) => ['nombre' => $g->first()->nombre, 'cantidad' => $g->count()])->sortByDesc('cantidad')->values()];
    }

    private function hidratar(Collection $preferencias): Collection
    {
        if ($preferencias->isEmpty()) {
            return $preferencias;
        }
        $pivotes = DB::table('preferencia_categoria')->whereIn('preferencia_id', $preferencias->pluck('id'))->get();
        $categorias = $this->catalogo->porIds('categoria', $pivotes->pluck('categoria_id'));
        foreach ($preferencias as $preferencia) {
            $ids = $pivotes->where('preferencia_id', $preferencia->id)->pluck('categoria_id');
            $preferencia->setRelation('categorias', $ids->map(fn ($id) => $categorias->get($id))->filter()->values());
        }

        return $preferencias;
    }

    private function validarCategorias(array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));
        if ($this->catalogo->porIds('categoria', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['categorias' => 'Selecciona categorías existentes en Catálogo.']);
        }

        return $ids;
    }

    private function guardarCategorias(PreferenciaTurista $preferencia, array $ids): void
    {
        DB::table('preferencia_categoria')->where('preferencia_id', $preferencia->id)->delete();
        foreach ($ids as $id) {
            DB::table('preferencia_categoria')->insert(['preferencia_id' => $preferencia->id, 'categoria_id' => $id]);
        }
    }
}
