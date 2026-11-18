<?php

namespace App\Modules\Valoraciones\Services;

use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Fluent;

class LecturaValoracionesCatalogo
{
    public function __construct(private readonly ClienteCatalogoValoraciones $cliente, private readonly AdaptadorValoracionCatalogo $adaptador) {}

    public function resumir(Collection $modelos, string $tipo): void
    {
        foreach ($modelos->chunk(100) as $grupo) {
            $resumenes = collect($this->cliente->resumenes($tipo, $grupo->pluck('id')->all()))->keyBy('valorable_id');
            foreach ($grupo as $modelo) {
                $resumen = $resumenes->get($modelo->id);
                $modelo->total_resenas = $resumen['total_resenas'] ?? 0;
                $modelo->promedio_puntuacion = (float) ($resumen['promedio_puntuacion'] ?? 0);
            }
        }
    }

    public function detalle(Fluent $modelo, string $tipo, ?int $usuario): void
    {
        $datos = $this->cliente->detalle($tipo, (string) $modelo->id);
        $valoraciones = collect($datos['valoraciones'])->map(fn (array $fila): VistaValoracionCatalogo => $this->adaptador->convertir($fila));
        $autores = $valoraciones->isEmpty() ? collect() : Usuario::query()->whereIn('id', $valoraciones->pluck('usuario_id')->unique())->get(['id', 'nombre', 'apellido'])->keyBy('id');
        foreach ($valoraciones as $valoracion) {
            $valoracion->usuario = $autores->get($valoracion->usuario_id);
        }
        $modelo->valoraciones = $valoraciones;
        $modelo->total_resenas = $datos['total_resenas'];
        $modelo->promedio_puntuacion = (float) $datos['promedio_puntuacion'];
        $modelo->distribucion_estrellas = $datos['distribucion_estrellas'];
        $modelo->mi_valoracion = $usuario === null ? null : $valoraciones->firstWhere('usuario_id', $usuario);
    }
}
