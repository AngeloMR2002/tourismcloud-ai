<?php

namespace App\Modules\Atractivos\Services;

use App\Modules\Valoraciones\Models\Valoracion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Compatibilidad temporal de lectura; no consulta atractivos ni modifica Valoraciones. */
class LecturaValoracionesAtractivo
{
    public function resumir(Collection $atractivos): void
    {
        if ($atractivos->isEmpty()) {
            return;
        }
        $resumen = DB::table('valoraciones')->where('valorable_type', 'atractivo')
            ->whereIn('valorable_id', $atractivos->pluck('id'))->select('valorable_id')
            ->selectRaw('count(*) as total, avg(puntuacion) as promedio')->groupBy('valorable_id')->get()->keyBy('valorable_id');
        foreach ($atractivos as $atractivo) {
            $dato = $resumen->get($atractivo->id);
            $atractivo->total_resenas = (int) ($dato->total ?? 0);
            $atractivo->promedio_puntuacion = round((float) ($dato->promedio ?? 0), 1);
        }
    }

    public function detalle(VistaAtractivoCatalogo $atractivo, ?int $usuario): void
    {
        $valoraciones = Valoracion::query()->with('usuario')->where('valorable_type', 'atractivo')
            ->where('valorable_id', $atractivo->id)->orderByDesc('created_at')->get();
        $atractivo->valoraciones = $valoraciones;
        $atractivo->total_resenas = $valoraciones->count();
        $atractivo->promedio_puntuacion = round((float) ($valoraciones->avg('puntuacion') ?? 0), 1);
        $atractivo->mi_valoracion = $usuario === null ? null : $valoraciones->firstWhere('usuario_id', $usuario);
        $distribucion = [];
        foreach ([5, 4, 3, 2, 1] as $estrella) {
            $cantidad = $valoraciones->where('puntuacion', $estrella)->count();
            $distribucion[$estrella] = ['estrella' => $estrella, 'cantidad' => $cantidad,
                'porcentaje' => $valoraciones->isEmpty() ? 0 : round($cantidad / $valoraciones->count() * 100, 1)];
        }
        $atractivo->distribucion_estrellas = $distribucion;
    }
}
