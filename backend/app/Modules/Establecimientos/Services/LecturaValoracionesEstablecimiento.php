<?php

namespace App\Modules\Establecimientos\Services;

use App\Modules\Valoraciones\Models\Valoracion;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Compatibilidad temporal de lectura; no consulta establecimientos ni modifica Valoraciones. */
class LecturaValoracionesEstablecimiento
{
    public function resumir(Collection $establecimientos): void
    {
        if ($establecimientos->isEmpty()) {
            return;
        }
        $resumen = DB::table('valoraciones')->where('valorable_type', 'establecimiento')
            ->whereIn('valorable_id', $establecimientos->pluck('id'))->select('valorable_id')
            ->selectRaw('count(*) as total, avg(puntuacion) as promedio')->groupBy('valorable_id')->get()->keyBy('valorable_id');
        foreach ($establecimientos as $establecimiento) {
            $dato = $resumen->get($establecimiento->id);
            $establecimiento->total_resenas = (int) ($dato->total ?? 0);
            $establecimiento->promedio_puntuacion = round((float) ($dato->promedio ?? 0), 1);
        }
    }

    public function detalle(VistaEstablecimientoCatalogo $establecimiento, ?int $usuario): void
    {
        $valoraciones = Valoracion::query()->with('usuario')->where('valorable_type', 'establecimiento')
            ->where('valorable_id', $establecimiento->id)->orderByDesc('created_at')->get();
        $establecimiento->valoraciones = $valoraciones;
        $establecimiento->total_resenas = $valoraciones->count();
        $establecimiento->promedio_puntuacion = round((float) ($valoraciones->avg('puntuacion') ?? 0), 1);
        $establecimiento->mi_valoracion = $usuario === null ? null : $valoraciones->firstWhere('usuario_id', $usuario);
        $distribucion = [];
        foreach ([5, 4, 3, 2, 1] as $estrella) {
            $cantidad = $valoraciones->where('puntuacion', $estrella)->count();
            $distribucion[$estrella] = ['estrella' => $estrella, 'cantidad' => $cantidad,
                'porcentaje' => $valoraciones->isEmpty() ? 0 : round($cantidad / $valoraciones->count() * 100, 1)];
        }
        $establecimiento->distribucion_estrellas = $distribucion;
    }
}
