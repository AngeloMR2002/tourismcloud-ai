<?php

namespace App\Modules\Atractivos\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Atractivos\Models\Atractivo;
use App\Modules\Atractivos\Models\Imagen;
use App\Modules\Destinos\Models\Destino;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class EscrituraAtractivos
{
    public function __construct(private readonly ValidadorAtractivo $validador, private readonly CargasAtractivo $cargas) {}

    public function crear(IdentidadVerificada $identidad, array $entrada): Atractivo
    {
        $datos = $this->validador->guardar($entrada, true);

        return $this->transaccion(function (array &$nuevos, array &$retirados) use ($identidad, $datos): Atractivo {
            $destino = Destino::query()->lockForUpdate()->find($datos['destino_id']);
            $this->autorizarDestino($identidad, $destino);
            $atractivo = new Atractivo($this->atributos($datos));
            $atractivo->imagen_portada = $this->cargas->consumir($identidad, $datos['portada_carga'], 'portada', $nuevos);
            $atractivo->save();
            $this->relaciones($identidad, $atractivo, $datos, $nuevos, $retirados);

            return $this->detalle($atractivo);
        });
    }

    public function actualizar(IdentidadVerificada $identidad, int $id, array $entrada): Atractivo
    {
        $datos = $this->validador->guardar($entrada, false);

        return $this->conPropiedad($identidad, $id, $datos, function (Atractivo $atractivo, array &$nuevos, array &$retirados) use ($identidad, $datos): Atractivo {
            $atractivo->fill($this->atributos($datos));
            if (isset($datos['portada_carga'])) {
                $retirados[] = $atractivo->imagen_portada;
                $atractivo->imagen_portada = $this->cargas->consumir($identidad, $datos['portada_carga'], 'portada', $nuevos);
            }
            $atractivo->save();
            $this->relaciones($identidad, $atractivo, $datos, $nuevos, $retirados);

            return $this->detalle($atractivo);
        });
    }

    public function estado(IdentidadVerificada $identidad, int $id, array $datos): Atractivo
    {
        return $this->actualizar($identidad, $id, $this->validador->estado($datos));
    }

    public function eliminar(IdentidadVerificada $identidad, int $id): void
    {
        $this->conPropiedad($identidad, $id, [], function (Atractivo $atractivo): void {
            $atractivo->delete();
        });
    }

    public function agregarImagenes(IdentidadVerificada $identidad, int $id, array $datos): Atractivo
    {
        return $this->actualizar($identidad, $id, ['galeria_cargas' => $this->validador->galeria($datos)]);
    }

    public function eliminarImagen(IdentidadVerificada $identidad, int $id, int $imagenId): void
    {
        $this->actualizar($identidad, $id, ['eliminar_imagenes' => [$imagenId]]);
    }

    /** Bloquea el recurso y sus destinos; la pertenencia se verifica con datos actuales. */
    private function conPropiedad(IdentidadVerificada $identidad, int $id, array $datos, Closure $accion): mixed
    {
        return $this->transaccion(function (array &$nuevos, array &$retirados) use ($identidad, $id, $datos, $accion): mixed {
            $atractivo = Atractivo::query()->lockForUpdate()->findOrFail($id);
            $ids = array_unique([$atractivo->destino_id, $datos['destino_id'] ?? $atractivo->destino_id]);
            $destinos = Destino::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($ids as $destinoId) {
                $this->autorizarDestino($identidad, $destinos->get($destinoId));
            }

            return $accion($atractivo, $nuevos, $retirados);
        });
    }

    private function autorizarDestino(IdentidadVerificada $identidad, ?Destino $destino): void
    {
        abort_unless($destino !== null && (string) $destino->operador_id === $identidad->identificador, 403);
    }

    private function atributos(array $datos): array
    {
        return Arr::except($datos, ['categorias', 'horarios', 'portada_carga', 'galeria_cargas', 'eliminar_imagenes']);
    }

    private function relaciones(IdentidadVerificada $identidad, Atractivo $atractivo, array $datos, array &$nuevos, array &$retirados): void
    {
        if (array_key_exists('categorias', $datos)) {
            $atractivo->categorias()->sync($datos['categorias']);
        }
        if (array_key_exists('horarios', $datos)) {
            DB::table('horarios')->where('atractivo_id', $atractivo->id)->delete();
            foreach ($datos['horarios'] as $dia => $horas) {
                if (! empty($horas['abre']) && ! empty($horas['cierra'])) {
                    DB::table('horarios')->insert([
                        'atractivo_id' => $atractivo->id, 'establecimiento_id' => null, 'dia' => $dia,
                        'hora_inicio' => $horas['abre'].':00', 'hora_fin' => $horas['cierra'].':00',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
        foreach ($datos['eliminar_imagenes'] ?? [] as $id) {
            $imagen = Imagen::query()->where('id', $id)->where('entidad_tipo', 'atractivo')
                ->where('entidad_id', $atractivo->id)->lockForUpdate()->firstOrFail();
            $retirados[] = $imagen->url;
            $imagen->delete();
        }
        $orden = (int) ($atractivo->imagenes()->max('orden') ?? -1) + 1;
        foreach ($datos['galeria_cargas'] ?? [] as $carga) {
            $ruta = $this->cargas->consumir($identidad, $carga, 'galeria', $nuevos);
            Imagen::create(['entidad_tipo' => 'atractivo', 'entidad_id' => $atractivo->id, 'url' => $ruta,
                'orden' => $orden++, 'alt_text' => $atractivo->nombre]);
        }
    }

    private function detalle(Atractivo $atractivo): Atractivo
    {
        $atractivo->load(['destino:id,nombre,estado', 'categorias:id,nombre', 'imagenes']);
        $atractivo->setAttribute('horarios_api', $atractivo->horarios);

        return $atractivo;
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

    /** Un fallo de limpieza posterior al commit no revierte ni oculta el resultado de negocio. */
    private function retirarArchivos(array $rutas): void
    {
        foreach (array_filter($rutas) as $ruta) {
            if (! str_starts_with($ruta, 'atractivos/portadas/') && ! str_starts_with($ruta, 'atractivos/galeria/')) {
                continue;
            }
            try {
                if (! Storage::disk('public')->delete($ruta)) {
                    report(new RuntimeException('No se pudo retirar un archivo de Atractivos.'));
                }
            } catch (Throwable) {
                report(new RuntimeException('No se pudo retirar un archivo de Atractivos.'));
            }
        }
    }
}
