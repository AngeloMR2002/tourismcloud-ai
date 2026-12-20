<?php

namespace App\Modules\Destinos\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Destinos\Models\Destino;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Alta y edición de destinos con su portada: los archivos solo se publican o retiran si la transacción confirma. */
class EscrituraDestinos
{
    public function __construct(private readonly PortadasDestino $portadas) {}

    public function crear(IdentidadVerificada $identidad, array $datos): Destino
    {
        return $this->transaccion(function (array &$nuevos) use ($identidad, $datos): Destino {
            $destino = new Destino($this->atributos($datos));
            if (isset($datos['portada_carga'])) {
                $destino->imagen_portada = $this->portadas->consumir($identidad, $datos['portada_carga'], $nuevos);
            }
            $destino->save();

            return $destino;
        });
    }

    public function actualizar(IdentidadVerificada $identidad, int $id, array $datos): Destino
    {
        return $this->transaccion(function (array &$nuevos, array &$retirados) use ($identidad, $id, $datos): Destino {
            $destino = Destino::query()->lockForUpdate()->findOrFail($id);
            $destino->fill($this->atributos($datos));
            if (isset($datos['portada_carga'])) {
                $retirados[] = $destino->imagen_portada;
                $destino->imagen_portada = $this->portadas->consumir($identidad, $datos['portada_carga'], $nuevos);
            } elseif ($datos['quitar_portada'] ?? false) {
                $retirados[] = $destino->imagen_portada;
                $destino->imagen_portada = null;
            }
            $destino->save();

            return $destino;
        });
    }

    private function atributos(array $datos): array
    {
        return Arr::except($datos, ['portada_carga', 'quitar_portada']);
    }

    private function transaccion(Closure $accion): Destino
    {
        $nuevos = [];
        $retirados = [];
        try {
            $resultado = DB::transaction(function () use ($accion, &$nuevos, &$retirados): Destino {
                return $accion($nuevos, $retirados);
            });
        } catch (Throwable $exception) {
            $this->portadas->retirar($nuevos);
            throw $exception;
        }
        $this->portadas->retirar($retirados);

        return $resultado;
    }
}
