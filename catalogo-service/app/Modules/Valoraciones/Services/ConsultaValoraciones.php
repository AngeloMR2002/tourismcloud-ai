<?php

namespace App\Modules\Valoraciones\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Establecimientos\Models\Establecimiento;
use App\Modules\Valoraciones\Models\Valoracion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ConsultaValoraciones
{
    public function detalle(string $tipo, string $id): array
    {
        $this->validarRecurso($tipo, $id);
        $valoraciones = Valoracion::query()->where('valorable_type', $tipo)->where('valorable_id', $id)
            ->orderByDesc('created_at')->orderByDesc('id')->get();

        return $this->resumen($tipo, $id, $valoraciones->countBy('puntuacion')) + ['valoraciones' => $valoraciones];
    }

    public function resumenes(string $tipo, array $ids): Collection
    {
        $recursos = $this->recursos($tipo)->whereIn('id', $ids)->pluck('id')->map(fn ($id): string => (string) $id)->flip();
        $conteos = Valoracion::query()->where('valorable_type', $tipo)->whereIn('valorable_id', $recursos->keys())
            ->select('valorable_id', 'puntuacion')->selectRaw('count(*) as cantidad')->groupBy('valorable_id', 'puntuacion')->get()->groupBy('valorable_id');

        return collect($ids)->map(fn ($id): string => (string) $id)->filter(fn (string $id): bool => $recursos->has($id))
            ->map(fn (string $id): array => $this->resumen($tipo, $id, ($conteos->get($id) ?? collect())->pluck('cantidad', 'puntuacion')))->values();
    }

    public function propia(IdentidadVerificada $identidad, string $tipo, string $id): ?Valoracion
    {
        $this->validarRecurso($tipo, $id);

        return Valoracion::query()->where('valorable_type', $tipo)->where('valorable_id', $id)
            ->where('usuario_id', $identidad->identificador)->first();
    }

    private function resumen(string $tipo, string $id, Collection $conteos): array
    {
        $total = (int) $conteos->sum();
        $suma = 0;
        $distribucion = [];
        foreach ([5, 4, 3, 2, 1] as $estrella) {
            $cantidad = (int) $conteos->get($estrella, 0);
            $suma += $estrella * $cantidad;
            $distribucion[$estrella] = ['estrella' => $estrella, 'cantidad' => $cantidad,
                'porcentaje' => $total === 0 ? 0.0 : round($cantidad / $total * 100, 1)];
        }

        return ['valorable_type' => $tipo, 'valorable_id' => $id, 'total_resenas' => $total,
            'promedio_puntuacion' => $total === 0 ? 0.0 : round($suma / $total, 1), 'distribucion_estrellas' => (object) $distribucion];
    }

    private function validarRecurso(string $tipo, string $id): void
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,18}\z/D', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0), 404);
        abort_unless($this->recursos($tipo)->whereKey($id)->exists(), 404);
    }

    private function recursos(string $tipo): Builder
    {
        return match ($tipo) {
            'atractivo' => Atractivo::query(),
            'establecimiento' => Establecimiento::query(),
            default => abort(404),
        };
    }
}
