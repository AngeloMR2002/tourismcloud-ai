<?php

namespace App\Services;

use App\Modules\Usuarios\Models\Usuario;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ClienteItinerary
{
    public function __construct(private readonly Request $request) {}

    public function usuario(): Usuario
    {
        $usuario = $this->request->user('web');
        abort_unless($usuario instanceof Usuario && $usuario->exists, 401);
        abort_unless($usuario->estado === 'activo', 403);

        return $usuario;
    }

    public function enviar(string $metodo, string $ruta, ?array $datos = null): ?array
    {
        $usuario = $this->usuario();
        $url = config('itinerary.url');
        $secreto = config('itinerary.secreto');
        $origen = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;

        abort_unless(is_array($origen)
            && ! isset($origen['user']) && ! isset($origen['pass']) && ! isset($origen['query']) && ! isset($origen['fragment'])
            && in_array($origen['path'] ?? '', ['', '/'], true)
            && (($origen['scheme'] ?? '') === 'https' || (
                ($origen['scheme'] ?? '') === 'http' && app()->environment(['local', 'testing'])
                && in_array($origen['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)
            ))
            && is_string($secreto) && strlen($secreto) >= 32 && trim($secreto) !== ''
            && $secreto !== config('app.key') && $secreto !== config('catalogo.identidad.secreto'),
            503, 'El servicio de itinerarios no está configurado.');

        if ($datos !== null && $usuario->isTurista()) {
            unset($datos['turista_id']);
        }

        $cuerpo = $datos === null ? '' : json_encode((object) $datos, JSON_THROW_ON_ERROR);
        $ahora = time();
        $token = JWT::encode([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-itinerary',
            'sub' => (string) $usuario->getAuthIdentifier(), 'rol' => $usuario->rol, 'estado' => $usuario->estado,
            'iat' => $ahora, 'exp' => $ahora + 30, 'jti' => bin2hex(random_bytes(16)),
            'method' => $metodo, 'target' => $ruta, 'content_type' => 'application/json',
            'body_sha256' => hash('sha256', $cuerpo),
        ], $secreto, 'HS256', 'itinerary-v1', ['typ' => 'tourismcloud-admin+jwt']);

        try {
            $respuesta = Http::acceptJson()->withToken($token)->withBody($cuerpo, 'application/json')
                ->withoutRedirecting()->connectTimeout(3)->timeout(10)->send($metodo, rtrim($url, '/').$ruta);
        } catch (ConnectionException) {
            abort(503, 'El servicio de itinerarios no está disponible.');
        }

        if ($respuesta->status() === 422 && is_array($errores = $respuesta->json('errors'))) {
            throw ValidationException::withMessages($errores);
        }

        if ($respuesta->status() === 409) {
            throw new ConflictHttpException;
        }

        abort_if($respuesta->notFound(), 404);
        abort_if($respuesta->forbidden(), 403);
        abort_if($respuesta->status() === 503, 503, 'El servicio de itinerarios no está disponible.');

        if ($metodo === 'DELETE' && $respuesta->noContent()) {
            return null;
        }

        $json = $respuesta->json();
        abort_unless(in_array($respuesta->status(), [200, 201], true) && is_array($json)
            && array_key_exists('data', $json) && (is_array($json['data']) || $json['data'] === null),
            502, 'Respuesta inválida del servicio de itinerarios.');

        return $json;
    }
}
