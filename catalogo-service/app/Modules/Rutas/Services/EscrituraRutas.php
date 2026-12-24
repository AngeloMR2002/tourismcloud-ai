<?php

namespace App\Modules\Rutas\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Destinos\Models\Destino;
use App\Modules\Rutas\Models\Ruta;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class EscrituraRutas
{
    public function __construct(private readonly ValidadorRuta $validador, private readonly CargasRuta $cargas) {}

    public function crear(IdentidadVerificada $identidad, array $entrada): Ruta
    {
        $datos = $this->validador->guardar($entrada, true);

        return $this->transaccion(function (array &$nuevos, array &$retirados) use ($identidad, $datos): Ruta {
            $this->validarDestino(Destino::query()->lockForUpdate()->find($datos['destino_id']), $identidad, false);
            $paradas = $this->validarParadas($datos['paradas'], (string) $datos['destino_id']);
            $ruta = new Ruta($this->atributos($datos));
            if (isset($datos['portada_carga'])) {
                $ruta->imagen_portada = $this->cargas->consumir($identidad, $datos['portada_carga'], 'portada', $nuevos);
            }
            $ruta->save();
            $this->reemplazarParadas($ruta, $paradas);

            return $this->detalle($ruta);
        });
    }

    public function actualizar(IdentidadVerificada $identidad, string $id, array $entrada): Ruta
    {
        $datos = $this->validador->guardar($entrada, false);

        return $this->conPropiedad($identidad, $id, $datos, function (Ruta $ruta, array &$nuevos, array &$retirados) use ($identidad, $datos): Ruta {
            $nuevoDestino = (string) ($datos['destino_id'] ?? $ruta->destino_id);
            $cambiaDestino = $nuevoDestino !== (string) $ruta->destino_id;
            $paradas = null;
            if (array_key_exists('paradas', $datos) || $cambiaDestino) {
                $paradas = $this->validarParadas($datos['paradas'] ?? $ruta->paradas()->pluck('atractivo_id')->all(), $nuevoDestino);
            }
            $ruta->fill($this->atributos($datos));
            if (isset($datos['portada_carga'])) {
                $retirados[] = $ruta->imagen_portada;
                $ruta->imagen_portada = $this->cargas->consumir($identidad, $datos['portada_carga'], 'portada', $nuevos);
            } elseif ($datos['quitar_portada'] ?? false) {
                $retirados[] = $ruta->imagen_portada;
                $ruta->imagen_portada = null;
            }
            $ruta->save();
            if ($paradas !== null) {
                $this->reemplazarParadas($ruta, $paradas);
            }

            return $this->detalle($ruta);
        });
    }

    public function estado(IdentidadVerificada $identidad, string $id, array $datos): Ruta
    {
        return $this->actualizar($identidad, $id, $this->validador->estado($datos));
    }

    public function eliminar(IdentidadVerificada $identidad, string $id): void
    {
        $this->conPropiedad($identidad, $id, [], function (Ruta $ruta, array &$nuevos, array &$retirados): void {
            $retirados[] = $ruta->imagen_portada;
            $ruta->delete();
        });
    }

    private function conPropiedad(IdentidadVerificada $identidad, string $id, array $datos, Closure $accion): mixed
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,18}\z/D', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0), 404);

        return $this->transaccion(function (array &$nuevos, array &$retirados) use ($identidad, $id, $datos, $accion): mixed {
            $ruta = Ruta::query()->lockForUpdate()->findOrFail($id);
            $ids = array_unique([(string) $ruta->destino_id, (string) ($datos['destino_id'] ?? $ruta->destino_id)]);
            $destinos = Destino::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actual = $destinos->get($ruta->destino_id);
            abort_unless($actual !== null && (string) $actual->operador_id === $identidad->identificador, 403);
            if (isset($datos['destino_id'])) {
                $this->validarDestino($destinos->get($datos['destino_id']), $identidad, (string) $datos['destino_id'] === (string) $ruta->destino_id);
            }

            return $accion($ruta, $nuevos, $retirados);
        });
    }

    private function validarDestino(?Destino $destino, IdentidadVerificada $identidad, bool $conservaActual): void
    {
        if ($destino === null) {
            throw ValidationException::withMessages(['destino_id' => 'El destino seleccionado no existe.']);
        }
        abort_unless((string) $destino->operador_id === $identidad->identificador, 403);
        if ($destino->estado !== 'activo' && ! $conservaActual) {
            throw ValidationException::withMessages(['destino_id' => 'Selecciona un destino activo.']);
        }
    }

    private function validarParadas(array $ids, string $destino): array
    {
        $ids = array_map(fn ($id): string => (string) $id, $ids);
        if (count($ids) < 2 || count(array_unique($ids)) !== count($ids)) {
            throw ValidationException::withMessages(['paradas' => 'Selecciona al menos dos atractivos distintos.']);
        }
        $validas = Atractivo::query()->whereIn('id', $ids)->where('destino_id', $destino)->where('estado', 'activo')
            ->orderBy('id')->lockForUpdate()->get(['id']);
        if ($validas->count() !== count($ids)) {
            throw ValidationException::withMessages(['paradas' => 'Las paradas deben ser atractivos activos del destino seleccionado.']);
        }

        return $ids;
    }

    private function reemplazarParadas(Ruta $ruta, array $ids): void
    {
        $ruta->paradas()->delete();
        foreach ($ids as $orden => $id) {
            $ruta->paradas()->create(['atractivo_id' => $id, 'orden' => $orden + 1]);
        }
    }

    private function atributos(array $datos): array
    {
        return Arr::except($datos, ['paradas', 'portada_carga', 'quitar_portada']);
    }

    private function detalle(Ruta $ruta): Ruta
    {
        return $ruta->load(['destino', 'paradas.atractivo'])->loadCount('paradas');
    }

    private function transaccion(Closure $accion): mixed
    {
        $nuevos = [];
        $retirados = [];
        try {
            $resultado = DB::transaction(function () use ($accion, &$nuevos, &$retirados): mixed {
                return $accion($nuevos, $retirados);
            });
        } catch (Throwable $exception) {
            $this->retirarArchivos($nuevos);
            throw $exception;
        }
        $this->retirarArchivos($retirados);

        return $resultado;
    }

    private function retirarArchivos(array $rutas): void
    {
        foreach (array_unique(array_filter($rutas)) as $ruta) {
            if (! is_string($ruta) || ! str_starts_with($ruta, 'rutas/portadas/')
                || str_contains($ruta, '..') || str_contains($ruta, '\\')) {
                continue;
            }
            try {
                if (! Storage::disk('public')->delete($ruta)) {
                    report(new RuntimeException('No se pudo retirar una portada de Rutas.'));
                }
            } catch (Throwable) {
                report(new RuntimeException('No se pudo retirar una portada de Rutas.'));
            }
        }
    }
}
