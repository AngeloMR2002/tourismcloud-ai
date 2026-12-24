<?php

namespace App\Modules\Preferencias\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Preferencias\Models\PreferenciaTurista;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EscrituraPreferencias
{
    public function __construct(private readonly ConsultaCategoriasCatalogo $catalogo) {}

    public function guardar(array $datos, IdentidadVerificada $identidad, ?string $id = null): PreferenciaTurista
    {
        $ids = collect($datos['categorias'] ?? [])->map(fn ($id) => (string) $id)->unique()->sort()->values();
        $categorias = $this->catalogo->porIds($ids, $identidad);

        if ($categorias->count() !== $ids->count()) {
            throw ValidationException::withMessages(['categorias' => 'Selecciona categorías existentes en Catálogo.']);
        }

        unset($datos['categorias']);
        $datos += ['hora_inicio_preferida' => null, 'hora_fin_preferida' => null];
        if ($identidad->rol === 'turista') {
            $datos['turista_id'] = $identidad->identificador;
        }

        try {
            return DB::transaction(function () use ($id, $datos, $ids, $categorias): PreferenciaTurista {
                $consulta = PreferenciaTurista::query();
                $creada = false;

                if ($id === null) {
                    $registro = $consulta->firstOrCreate(['turista_id' => $datos['turista_id']], $datos);
                    $consulta = PreferenciaTurista::query()->where('turista_id', $datos['turista_id']);
                    $id = (string) $registro->getKey();
                    $creada = $registro->wasRecentlyCreated;
                }

                $preferencia = $consulta->lockForUpdate()->findOrFail($id);
                $preferencia->fill($datos)->save();
                $preferencia->wasRecentlyCreated = $creada;

                DB::table('preferencia_categoria')->where('preferencia_id', $id)->delete();
                if ($ids->isNotEmpty()) {
                    DB::table('preferencia_categoria')->insert(
                        $ids->map(fn ($categoriaId) => ['preferencia_id' => $id, 'categoria_id' => $categoriaId])->all(),
                    );
                }

                return $preferencia->setRelation('categorias', $ids->map(fn ($id) => $categorias->get($id)));
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($id === null) {
                throw $exception;
            }

            throw new HttpResponseException(response()->json(['error' => [
                'codigo' => 'turista_ya_tiene_preferencia',
                'mensaje' => 'El turista destinatario ya tiene una preferencia.',
            ]], 409));
        }
    }
}
