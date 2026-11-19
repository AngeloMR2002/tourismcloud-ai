<?php

namespace App\Modules\Preferencias\Services;

use App\Auth\IdentidadVerificada;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class ConsultaCategoriasCatalogo
{
    public function porIds(iterable $ids, IdentidadVerificada $identidad): Collection
    {
        $categorias = collect();

        foreach (collect($ids)->map(fn ($id) => (string) $id)->unique()->values()->chunk(100) as $grupo) {
            $categorias = $categorias->merge($this->consultar($grupo->values()->all(), $identidad));
        }

        return $categorias->keyBy('id');
    }

    private function consultar(array $ids, IdentidadVerificada $identidad): array
    {
        $url = config('catalogo.url');
        $secreto = config('catalogo.secreto');
        $origen = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;

        if (! is_array($origen) || isset($origen['user']) || isset($origen['pass']) || isset($origen['query'])
            || isset($origen['fragment']) || ! in_array($origen['path'] ?? '', ['', '/'], true)
            || (($origen['scheme'] ?? '') !== 'https' && ! (
                ($origen['scheme'] ?? '') === 'http' && app()->environment(['local', 'testing'])
                && in_array($origen['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)
            ))
            || ! is_string($secreto) || strlen($secreto) < 32 || trim($secreto) === ''
            || $secreto === config('identidad_firmada.secreto') || $secreto === config('app.key')) {
            $this->noDisponible();
        }

        $ruta = '/api/consulta-catalogo/categoria?'.http_build_query(['ids' => $ids], '', '&', PHP_QUERY_RFC3986);
        $ahora = time();
        $token = JWT::encode([
            'ver' => 1,
            'iss' => 'tourismcloud-monolito',
            'aud' => 'tourismcloud-catalogo',
            'sub' => $identidad->identificador,
            'rol' => $identidad->rol,
            'estado' => $identidad->estado,
            'iat' => $ahora,
            'exp' => $ahora + 20,
            'jti' => bin2hex(random_bytes(16)),
            'method' => 'GET',
            'target' => $ruta,
            'content_type' => 'application/json',
            'body_sha256' => hash('sha256', ''),
        ], $secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);

        try {
            $respuesta = Http::acceptJson()->withToken($token)->withBody('', 'application/json')
                ->withoutRedirecting()->connectTimeout(2)->timeout(5)->get(rtrim($url, '/').$ruta);
        } catch (ConnectionException) {
            $this->noDisponible();
        }

        $pagina = $respuesta->json('data');
        if (! $respuesta->ok() || ! is_array($pagina) || ($pagina['current_page'] ?? null) !== 1
            || ($pagina['last_page'] ?? null) !== 1 || ! is_array($pagina['data'] ?? null)
            || ! array_is_list($pagina['data'])) {
            $this->noDisponible();
        }

        $categorias = [];
        foreach ($pagina['data'] as $fila) {
            if (! is_array($fila) || ! in_array($fila['id'] ?? null, $ids, true) || ! is_string($fila['nombre'] ?? null)) {
                $this->noDisponible();
            }

            $categorias[] = ['id' => $fila['id'], 'nombre' => $fila['nombre']];
        }

        return $categorias;
    }

    private function noDisponible(): never
    {
        throw new HttpResponseException(response()->json(['error' => [
            'codigo' => 'catalogo_no_disponible',
            'mensaje' => 'No se pudieron consultar las categorías de Catálogo.',
        ]], 503));
    }
}
