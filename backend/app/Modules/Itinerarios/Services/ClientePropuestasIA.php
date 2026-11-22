<?php

namespace App\Modules\Itinerarios\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class ClientePropuestasIA
{
    public function enviar(Request $request, string $metodo, string $ruta, array $datos = []): array
    {
        $url = config('services.ai.url');
        $origen = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;
        abort_unless(is_array($origen)
            && ! isset($origen['user']) && ! isset($origen['pass']) && ! isset($origen['query']) && ! isset($origen['fragment'])
            && in_array($origen['path'] ?? '', ['', '/'], true)
            && (($origen['scheme'] ?? '') === 'https' || (
                ($origen['scheme'] ?? '') === 'http' && app()->environment(['local', 'testing'])
                && in_array($origen['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)
            )), 503, 'El servicio de IA no está configurado.');

        $nombre = config('session.cookie');
        $patron = '/(?:^|;\s*)'.preg_quote($nombre, '/').'=([^;\s,]+)(?:;|$)/';
        abort_unless(preg_match($patron, (string) $request->header('Cookie'), $cookie) === 1, 401);
        try {
            $cliente = Http::acceptJson()->withHeaders(['Cookie' => $nombre.'='.$cookie[1]])
                ->withoutRedirecting()->connectTimeout(3)->timeout($metodo === 'POST' ? 90 : 15);
            $respuesta = $metodo === 'POST'
                ? $cliente->post(rtrim($url, '/').$ruta, $datos)
                : $cliente->get(rtrim($url, '/').$ruta);
        } catch (ConnectionException) {
            abort(503, 'El servicio de IA no está disponible.');
        }

        if ($respuesta->unprocessableEntity() && is_array($errores = $respuesta->json('errors'))) {
            throw ValidationException::withMessages($errores);
        }

        abort_if(in_array($respuesta->status(), [401, 403, 404], true), $respuesta->status());
        $resultado = $respuesta->json();
        abort_unless($respuesta->successful() && is_array($resultado), 503, 'No se pudo consultar el servicio de IA.');

        return $resultado;
    }
}
