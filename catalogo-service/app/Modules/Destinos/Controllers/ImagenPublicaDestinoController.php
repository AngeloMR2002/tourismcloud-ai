<?php

namespace App\Modules\Destinos\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Destinos\Services\PortadasDestino;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImagenPublicaDestinoController extends Controller
{
    /** Sirve únicamente portadas de Destinos cuando no hay enlace de storage. */
    public function __invoke(string $archivo): StreamedResponse
    {
        $ruta = PortadasDestino::CARPETA.$archivo;
        /** @var FilesystemAdapter $disco */
        $disco = Storage::disk('public');
        abort_unless($disco->exists($ruta), 404);

        return $disco->response($ruta, null, [
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
