<?php

namespace App\Modules\Usuarios\Services;

use App\Modules\Usuarios\Models\Organizacion;
use App\Services\DirectorioEmpresas;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Guarda la configuración del portal y su logo, y renueva la caché de los portales. */
class GuardarConfiguracionEmpresa
{
    public function __construct(private readonly DirectorioEmpresas $directorio) {}

    /** @param array<string, mixed> $datos */
    public function guardar(Organizacion $empresa, array $datos, ?UploadedFile $logo, bool $quitarLogo): void
    {
        $disco = Storage::disk(config('app.empresas_disco'));
        $anterior = $empresa->logo_ruta;
        $nuevo = null;

        if ($logo !== null) {
            // Nombre aleatorio: el nombre original del archivo nunca llega al disco.
            $nuevo = $logo->storeAs('empresas/'.$empresa->id, 'logo-'.Str::random(24).'.'.$logo->extension(), [
                'disk' => config('app.empresas_disco'),
            ]);
            abort_if($nuevo === false, 503, 'No se pudo guardar el logo.');
        }

        $campos = collect($datos)->only([
            'nombre', 'ruc', 'slug', 'descripcion', 'idioma', 'color_primario', 'whatsapp', 'correo_contacto',
        ])->all();

        if ($nuevo !== null) {
            $campos['logo_ruta'] = $nuevo;
        } elseif ($quitarLogo) {
            $campos['logo_ruta'] = null;
        }

        try {
            DB::transaction(fn () => $empresa->update($campos));
        } catch (\Throwable $error) {
            if ($nuevo !== null) {
                $disco->delete($nuevo);
            }
            throw $error;
        }

        if ($anterior !== null && $anterior !== $empresa->logo_ruta) {
            $disco->delete($anterior);
        }

        $this->directorio->olvidar();
    }
}
