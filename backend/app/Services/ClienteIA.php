<?php

namespace App\Services;

use App\Modules\Usuarios\Models\Usuario;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Cliente de ai-service. Cada petición lleva una afirmación de identidad de un solo uso,
 * firmada para la audiencia de la IA y ligada al método, la ruta y el cuerpo enviados.
 */
final class ClienteIA
{
    public function __construct(private readonly Request $request) {}

    /** @param  array<string, mixed>|null  $datos */
    public function enviar(string $metodo, string $ruta, ?array $datos = null): array
    {
        $usuario = $this->request->user('web');
        abort_unless($usuario instanceof Usuario && $usuario->exists, 401);
        abort_unless($usuario->estado === 'activo', 403);

        $url = config('services.ai.url');
        $secreto = config('services.ai.secreto');
        $origen = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;
        abort_unless(is_array($origen)
            && ! isset($origen['user']) && ! isset($origen['pass']) && ! isset($origen['query']) && ! isset($origen['fragment'])
            && in_array($origen['path'] ?? '', ['', '/'], true)
            && (($origen['scheme'] ?? '') === 'https' || (
                ($origen['scheme'] ?? '') === 'http' && OrigenServicio::permiteHttp($origen['host'] ?? null)
            ))
            && is_string($secreto) && strlen($secreto) >= 32 && trim($secreto) !== ''
            && ! in_array($secreto, [config('app.key'), config('catalogo.identidad.secreto'), config('itinerary.secreto')], true),
            503, 'El servicio de IA no está configurado.');

        $cuerpo = $datos === null ? '' : json_encode((object) $datos, JSON_THROW_ON_ERROR);

        try {
            // Cada intento firma un token nuevo: los tokens son de un solo uso.
            $respuesta = LlamadaServicio::ejecutar('ai', $metodo, fn () => Http::acceptJson()
                ->withToken($this->firmar($usuario, $metodo, $ruta, $cuerpo, $secreto))
                ->withBody($cuerpo, 'application/json')
                ->withoutRedirecting()->connectTimeout(3)->timeout($metodo === 'POST' ? 90 : 15)
                ->send($metodo, rtrim($url, '/').$ruta));
        } catch (ConnectionException) {
            abort(503, 'El servicio de IA no está disponible.');
        }

        if ($respuesta->unprocessableEntity() && is_array($errores = $respuesta->json('errors'))) {
            throw ValidationException::withMessages($errores);
        }

        // Un 401 indica que ai-service rechazó la firma del backend: es un fallo de integración, no del usuario.
        abort_if($respuesta->unauthorized(), 503, 'El servicio de IA rechazó la identidad del backend.');
        abort_if(in_array($respuesta->status(), [403, 404], true), $respuesta->status());
        // ai-service tiene su propio límite por usuario (más holgado que el del backend).
        abort_if($respuesta->tooManyRequests(), 429, 'Has superado el límite de solicitudes a la IA. Inténtalo de nuevo en unos minutos.');
        $resultado = $respuesta->json();
        abort_unless($respuesta->successful() && is_array($resultado), 503, 'No se pudo consultar el servicio de IA.');

        return $resultado;
    }

    /** Afirmación de identidad de un solo uso, ligada al método, la ruta y el cuerpo de la petición. */
    private function firmar(Usuario $usuario, string $metodo, string $ruta, string $cuerpo, string $secreto): string
    {
        // El personal de una empresa desactivada no obtiene identidad para los servicios.
        abort_unless($usuario->perteneceAEmpresaActiva(), 403, 'La empresa del usuario está desactivada.');

        $ahora = time();

        return JWT::encode([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-ai',
            'sub' => (string) $usuario->getAuthIdentifier(), 'rol' => $usuario->rol, 'estado' => $usuario->estado,
            'org' => $usuario->organizacion_id === null ? null : (string) $usuario->organizacion_id,
            'iat' => $ahora, 'exp' => $ahora + 30, 'jti' => bin2hex(random_bytes(16)),
            'method' => $metodo, 'target' => $ruta, 'content_type' => 'application/json',
            'body_sha256' => hash('sha256', $cuerpo),
        ], $secreto, 'HS256', 'ai-v1', ['typ' => 'tourismcloud-admin+jwt']);
    }
}
