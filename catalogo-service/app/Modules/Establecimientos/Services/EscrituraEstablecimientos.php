<?php

namespace App\Modules\Establecimientos\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Atractivos\Models\Imagen;
use App\Modules\Destinos\Models\Destino;
use App\Modules\Establecimientos\Models\Establecimiento;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class EscrituraEstablecimientos
{
    public function __construct(private readonly ValidadorEstablecimiento $validador, private readonly CargasEstablecimiento $cargas) {}

    public function crear(IdentidadVerificada $identidad, array $entrada): Establecimiento
    {
        $datos = $this->validador->guardar($entrada, true);

        return $this->transaccion(function (array &$nuevos, array &$retirados) use ($identidad, $datos): Establecimiento {
            $destino = Destino::query()->lockForUpdate()->find($datos['destino_id']);
            $this->validarDestino($destino);
            $establecimiento = new Establecimiento($this->atributos($datos));
            $establecimiento->proveedor_id = $identidad->identificador;
            $establecimiento->imagen_portada = $this->cargas->consumir($identidad, $datos['portada_carga'], 'portada', $nuevos);
            $establecimiento->save();
            $this->relaciones($identidad, $establecimiento, $datos, $nuevos, $retirados);

            return $this->detalle($establecimiento);
        });
    }

    public function actualizar(IdentidadVerificada $identidad, string $id, array $entrada): Establecimiento
    {
        $datos = $this->validador->guardar($entrada, false);

        return $this->conPropiedad($identidad, $id, $datos, function (Establecimiento $establecimiento, array &$nuevos, array &$retirados) use ($identidad, $datos): Establecimiento {
            $establecimiento->fill($this->atributos($datos));
            if (isset($datos['portada_carga'])) {
                $retirados[] = $establecimiento->imagen_portada;
                $establecimiento->imagen_portada = $this->cargas->consumir($identidad, $datos['portada_carga'], 'portada', $nuevos);
            }
            $establecimiento->save();
            $this->relaciones($identidad, $establecimiento, $datos, $nuevos, $retirados);

            return $this->detalle($establecimiento);
        });
    }

    public function estado(IdentidadVerificada $identidad, string $id, array $datos): Establecimiento
    {
        return $this->actualizar($identidad, $id, $this->validador->estado($datos));
    }

    public function eliminar(IdentidadVerificada $identidad, string $id): void
    {
        $this->conPropiedad($identidad, $id, [], function (Establecimiento $establecimiento): void {
            $establecimiento->delete();
        });
    }

    public function agregarImagenes(IdentidadVerificada $identidad, string $id, array $datos): Establecimiento
    {
        return $this->actualizar($identidad, $id, ['galeria_cargas' => $this->validador->galeria($datos)]);
    }

    public function eliminarImagen(IdentidadVerificada $identidad, string $id, string $imagenId): void
    {
        $this->actualizar($identidad, $id, ['eliminar_imagenes' => [$imagenId]]);
    }

    /** Bloquea el registro y comprueba su proveedor actual antes de modificarlo. */
    private function conPropiedad(IdentidadVerificada $identidad, string $id, array $datos, Closure $accion): mixed
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,18}\z/D', $id) === 1
            && (strlen($id) < 19 || strcmp($id, '9223372036854775807') <= 0), 404);

        return $this->transaccion(function (array &$nuevos, array &$retirados) use ($identidad, $id, $datos, $accion): mixed {
            $establecimiento = Establecimiento::query()->lockForUpdate()->findOrFail($id);
            abort_unless((string) $establecimiento->proveedor_id === $identidad->identificador, 403);
            if (isset($datos['destino_id'])) {
                $this->validarDestino(Destino::query()->lockForUpdate()->find($datos['destino_id']));
            }

            return $accion($establecimiento, $nuevos, $retirados);
        });
    }

    private function validarDestino(?Destino $destino): void
    {
        if ($destino === null) {
            throw ValidationException::withMessages(['destino_id' => 'El destino seleccionado no existe.']);
        }
    }

    private function atributos(array $datos): array
    {
        return Arr::except($datos, ['categorias', 'horarios', 'portada_carga', 'galeria_cargas', 'eliminar_imagenes']);
    }

    private function relaciones(IdentidadVerificada $identidad, Establecimiento $establecimiento, array $datos, array &$nuevos, array &$retirados): void
    {
        if (array_key_exists('categorias', $datos)) {
            $establecimiento->categorias()->sync($datos['categorias']);
        }
        if (array_key_exists('horarios', $datos)) {
            DB::table('horarios')->where('establecimiento_id', $establecimiento->id)->delete();
            foreach ($datos['horarios'] as $dia => $horas) {
                if (! empty($horas['abre']) && ! empty($horas['cierra'])) {
                    DB::table('horarios')->insert([
                        'establecimiento_id' => $establecimiento->id, 'atractivo_id' => null, 'dia' => $dia,
                        'hora_inicio' => $horas['abre'].':00', 'hora_fin' => $horas['cierra'].':00',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
        foreach ($datos['eliminar_imagenes'] ?? [] as $id) {
            $imagen = Imagen::query()->where('id', $id)->where('entidad_tipo', 'establecimiento')
                ->where('entidad_id', $establecimiento->id)->lockForUpdate()->firstOrFail();
            $retirados[] = $imagen->url;
            $imagen->delete();
        }
        $orden = (int) ($establecimiento->imagenes()->max('orden') ?? -1) + 1;
        foreach ($datos['galeria_cargas'] ?? [] as $carga) {
            $ruta = $this->cargas->consumir($identidad, $carga, 'galeria', $nuevos);
            Imagen::create(['entidad_tipo' => 'establecimiento', 'entidad_id' => $establecimiento->id, 'url' => $ruta,
                'orden' => $orden++, 'alt_text' => $establecimiento->nombre]);
        }
    }

    private function detalle(Establecimiento $establecimiento): Establecimiento
    {
        $establecimiento->load(['destino:id,nombre,estado', 'categorias:id,nombre', 'imagenes']);
        $establecimiento->setAttribute('horarios_api', $establecimiento->horarios);

        return $establecimiento;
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
            if (! str_starts_with($ruta, 'establecimientos/portadas/') && ! str_starts_with($ruta, 'establecimientos/galeria/')) {
                continue;
            }
            try {
                if (! Storage::disk('public')->delete($ruta)) {
                    report(new RuntimeException('No se pudo retirar un archivo de Establecimientos.'));
                }
            } catch (Throwable) {
                report(new RuntimeException('No se pudo retirar un archivo de Establecimientos.'));
            }
        }
    }
}
