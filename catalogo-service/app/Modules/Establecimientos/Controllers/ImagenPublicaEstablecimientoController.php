<?php

namespace App\Modules\Establecimientos\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImagenPublicaEstablecimientoController extends Controller
{
    /** Sirve únicamente archivos públicos de Establecimientos cuando no hay enlace de storage. */
    public function __invoke(string $carpeta, string $archivo): StreamedResponse
    {
        $ruta = 'establecimientos/'.$carpeta.'/'.$archivo;
        /** @var FilesystemAdapter $disco */
        $disco = Storage::disk('public');
        abort_unless($disco->exists($ruta), 404);

        return $disco->response($ruta, null, [
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
