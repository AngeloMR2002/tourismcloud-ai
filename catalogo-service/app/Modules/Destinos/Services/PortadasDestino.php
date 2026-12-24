<?php

namespace App\Modules\Destinos\Services;

use App\Auth\IdentidadVerificada;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Portadas de destinos en dos pasos, como las de rutas: el administrador sube la imagen (carga temporal de una
 * hora en el disco local) y la consume al guardar el destino, que la publica en el disco público.
 */
class PortadasDestino
{
    /** Reglas de validación. Públicas para generar con ellas el contrato OpenAPI. */
    public const array REGLAS_IMAGEN = ['imagen' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']];

    /** Carpeta pública de las portadas; la ruta web y el gateway solo sirven archivos de aquí. */
    public const string CARPETA = 'destinos/portadas/';

    public function recibir(IdentidadVerificada $identidad, Request $request): array
    {
        $mime = strtolower(trim($request->header('Content-Type', '')));
        $extension = match ($mime) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            default => null,
        };
        abort_if($extension === null, 415, 'Formato de imagen no admitido.');
        $bytes = $request->getContent();
        abort_if(is_string($bytes) && strlen($bytes) > 5120 * 1024, 413, 'La portada supera 5120 KB.');
        if (! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages(['imagen' => 'La imagen es obligatoria y no puede superar 5120 KB.']);
        }
        $temporal = tempnam(sys_get_temp_dir(), 'destino_');
        if ($temporal === false) {
            throw new RuntimeException('No se pudo preparar la imagen.');
        }
        try {
            if (file_put_contents($temporal, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('No se pudo preparar la imagen.');
            }
            $archivo = new UploadedFile($temporal, 'imagen.'.$extension, $mime, null, true);
            Validator::make(['imagen' => $archivo], self::REGLAS_IMAGEN)->validate();
            if ($archivo->getMimeType() !== $mime) {
                throw ValidationException::withMessages(['imagen' => 'El contenido no coincide con el formato declarado.']);
            }
            $id = (string) Str::uuid();
            $ruta = 'destinos/cargas/'.$id.'.'.$extension;
            try {
                if (! Storage::disk('local')->put($ruta, $bytes)) {
                    throw new RuntimeException('No se pudo guardar la imagen temporal.');
                }
                DB::table('destino_cargas')->insert([
                    'id' => $id, 'usuario_id' => $identidad->identificador, 'ruta' => $ruta,
                    'expira_at' => now()->addHour(), 'consumida_at' => null, 'created_at' => now(),
                ]);
            } catch (Throwable $exception) {
                Storage::disk('local')->delete($ruta);
                throw $exception;
            }

            return ['id' => $id, 'tipo' => 'portada', 'expira_at' => now()->addHour()->toISOString()];
        } finally {
            if (is_file($temporal)) {
                unlink($temporal);
            }
        }
    }

    /** Debe ejecutarse dentro de la transacción de escritura del destino. */
    public function consumir(IdentidadVerificada $identidad, string $id, array &$nuevos): string
    {
        $carga = DB::table('destino_cargas')->where('id', $id)->lockForUpdate()->first();
        if ($carga === null || (string) $carga->usuario_id !== $identidad->identificador
            || $carga->consumida_at !== null || $carga->expira_at <= now()->toDateTimeString()) {
            throw ValidationException::withMessages(['portada_carga' => 'La carga no está disponible, ha caducado o ya fue utilizada.']);
        }
        $bytes = Storage::disk('local')->get($carga->ruta);
        if (! is_string($bytes)) {
            throw new RuntimeException('No se pudo recuperar la imagen temporal.');
        }
        $ruta = self::CARPETA.Str::uuid().'.'.pathinfo($carga->ruta, PATHINFO_EXTENSION);
        $nuevos[] = $ruta;
        if (! Storage::disk('public')->put($ruta, $bytes)) {
            throw new RuntimeException('No se pudo guardar la imagen.');
        }
        DB::table('destino_cargas')->where('id', $id)->update(['consumida_at' => now()]);

        return $ruta;
    }

    /** Un fallo de limpieza posterior al commit no revierte ni oculta el resultado de negocio. */
    public function retirar(array $rutas): void
    {
        foreach (array_unique(array_filter($rutas)) as $ruta) {
            if (! is_string($ruta) || ! str_starts_with($ruta, self::CARPETA)
                || str_contains($ruta, '..') || str_contains($ruta, '\\')) {
                continue;
            }
            try {
                if (! Storage::disk('public')->delete($ruta)) {
                    report(new RuntimeException('No se pudo retirar una portada de Destinos.'));
                }
            } catch (Throwable) {
                report(new RuntimeException('No se pudo retirar una portada de Destinos.'));
            }
        }
    }

    public function limpiar(): int
    {
        $total = 0;
        DB::table('destino_cargas')->where(function ($query): void {
            $query->where('expira_at', '<=', now())->orWhereNotNull('consumida_at');
        })->orderBy('id')->chunkById(100, function ($cargas) use (&$total): void {
            foreach ($cargas as $carga) {
                $total += DB::transaction(function () use ($carga): int {
                    $actual = DB::table('destino_cargas')->where('id', $carga->id)->lockForUpdate()->first();
                    if ($actual === null || ($actual->consumida_at === null && $actual->expira_at > now()->toDateTimeString())) {
                        return 0;
                    }
                    if (! Storage::disk('local')->delete($actual->ruta)) {
                        throw new RuntimeException('No se pudo eliminar una carga temporal.');
                    }

                    return DB::table('destino_cargas')->where('id', $actual->id)->delete();
                });
            }
        });

        return $total;
    }
}
