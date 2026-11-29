<?php

namespace App\Modules\Rutas\Services;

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

class CargasRuta
{
    /** Reglas de validación. Públicas para generar con ellas el contrato OpenAPI. */
    public const array REGLAS_IMAGEN = ['imagen' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']];

    public function recibir(IdentidadVerificada $identidad, Request $request, string $tipo): array
    {
        abort_unless(in_array($tipo, ['portada'], true), 404);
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
        $temporal = tempnam(sys_get_temp_dir(), 'ruta_');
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
            $ruta = 'rutas/cargas/'.$id.'.'.$extension;
            try {
                if (! Storage::disk('local')->put($ruta, $bytes)) {
                    throw new RuntimeException('No se pudo guardar la imagen temporal.');
                }
                DB::table('ruta_cargas')->insert([
                    'id' => $id, 'operador_id' => $identidad->identificador, 'tipo' => $tipo, 'ruta' => $ruta,
                    'expira_at' => now()->addHour(), 'consumida_at' => null, 'created_at' => now(),
                ]);
            } catch (Throwable $exception) {
                Storage::disk('local')->delete($ruta);
                throw $exception;
            }

            return ['id' => $id, 'tipo' => $tipo, 'expira_at' => now()->addHour()->toISOString()];
        } finally {
            if (is_file($temporal)) {
                unlink($temporal);
            }
        }
    }

    /** Debe ejecutarse dentro de la transacción de escritura de la ruta. */
    public function consumir(IdentidadVerificada $identidad, string $id, string $tipo, array &$nuevos): string
    {
        $carga = DB::table('ruta_cargas')->where('id', $id)->lockForUpdate()->first();
        if ($carga === null || (string) $carga->operador_id !== $identidad->identificador
            || $carga->tipo !== $tipo || $carga->consumida_at !== null || $carga->expira_at <= now()->toDateTimeString()) {
            throw ValidationException::withMessages(['portada_carga' => 'La carga no está disponible, ha caducado o ya fue utilizada.']);
        }
        $bytes = Storage::disk('local')->get($carga->ruta);
        if (! is_string($bytes)) {
            throw new RuntimeException('No se pudo recuperar la imagen temporal.');
        }
        $ruta = 'rutas/portadas/'.Str::uuid().'.'.pathinfo($carga->ruta, PATHINFO_EXTENSION);
        $nuevos[] = $ruta;
        if (! Storage::disk('public')->put($ruta, $bytes)) {
            throw new RuntimeException('No se pudo guardar la imagen.');
        }
        DB::table('ruta_cargas')->where('id', $id)->update(['consumida_at' => now()]);

        return $ruta;
    }

    public function limpiar(): int
    {
        $total = 0;
        DB::table('ruta_cargas')->where(function ($query): void {
            $query->where('expira_at', '<=', now())->orWhereNotNull('consumida_at');
        })->orderBy('id')->chunkById(100, function ($cargas) use (&$total): void {
            foreach ($cargas as $carga) {
                $total += DB::transaction(function () use ($carga): int {
                    $actual = DB::table('ruta_cargas')->where('id', $carga->id)->lockForUpdate()->first();
                    if ($actual === null || ($actual->consumida_at === null && $actual->expira_at > now()->toDateTimeString())) {
                        return 0;
                    }
                    if (! Storage::disk('local')->delete($actual->ruta)) {
                        throw new RuntimeException('No se pudo eliminar una carga temporal.');
                    }

                    return DB::table('ruta_cargas')->where('id', $actual->id)->delete();
                });
            }
        });

        return $total;
    }
}
