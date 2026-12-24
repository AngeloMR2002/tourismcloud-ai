<?php

namespace App\Services;

use App\Auth\IdentidadVerificada;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class ConsultaCatalogo
{
    public function buscar(string $tipo, array $filtros, IdentidadVerificada $identidad): Collection
    {
        $resultados = collect();
        $numero = 1;

        do {
            $pagina = $this->consultar($tipo, $filtros + ($numero === 1 ? [] : ['page' => $numero]), $numero, $identidad);
            foreach ($pagina['data'] as $fila) {
                if (! is_array($fila) || ! is_string($fila['id'] ?? null)
                    || filter_var($fila['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
                    || ! is_string($fila['nombre'] ?? null)
                    || (isset($filtros['ids']) && ! in_array($fila['id'], $filtros['ids'], true))) {
                    $this->noDisponible();
                }

                $resultados->put($fila['id'], $fila);
            }
            $numero++;
        } while ($numero <= $pagina['last_page']);

        return $resultados;
    }

    private function consultar(string $tipo, array $filtros, int $numero, IdentidadVerificada $identidad): array
    {
        $url = config('catalogo.url');
        $secreto = config('catalogo.secreto');
        $origen = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;

        if (! is_array($origen) || isset($origen['user']) || isset($origen['pass']) || isset($origen['query'])
            || isset($origen['fragment']) || ! in_array($origen['path'] ?? '', ['', '/'], true)
            || (($origen['scheme'] ?? '') !== 'https' && ! (
                ($origen['scheme'] ?? '') === 'http' && OrigenServicio::permiteHttp($origen['host'] ?? null)
            ))
            || ! is_string($secreto) || strlen($secreto) < 32 || trim($secreto) === ''
            || $secreto === config('identidad_firmada.secreto') || $secreto === config('app.key')) {
            $this->noDisponible();
        }

        $query = http_build_query($filtros, '', '&', PHP_QUERY_RFC3986);
        $ruta = '/api/consulta-catalogo/'.$tipo.($query === '' ? '' : '?'.$query);
        try {
            // Cada intento firma un token nuevo: los tokens son de un solo uso.
            $respuesta = LlamadaServicio::ejecutar('catalogo', 'GET', function () use ($identidad, $ruta, $secreto, $url) {
                $ahora = time();
                $token = JWT::encode([
                    'ver' => 1,
                    'iss' => 'tourismcloud-monolito',
                    'aud' => 'tourismcloud-catalogo',
                    'sub' => $identidad->identificador,
                    'rol' => $identidad->rol,
                    'estado' => $identidad->estado,
                    'org' => $identidad->organizacion,
                    'iat' => $ahora,
                    'exp' => $ahora + 20,
                    'jti' => bin2hex(random_bytes(16)),
                    'method' => 'GET',
                    'target' => $ruta,
                    'content_type' => 'application/json',
                    'body_sha256' => hash('sha256', ''),
                ], $secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);

                return Http::acceptJson()->withToken($token)->withBody('', 'application/json')
                    ->withoutRedirecting()->connectTimeout(2)->timeout(5)->get(rtrim($url, '/').$ruta);
            });
        } catch (ConnectionException) {
            $this->noDisponible();
        }

        $pagina = $respuesta->json('data');
        if (! $respuesta->ok() || ! is_array($pagina) || ($pagina['current_page'] ?? null) !== $numero
            || ! is_int($pagina['last_page'] ?? null) || $pagina['last_page'] < $numero
            || ! is_array($pagina['data'] ?? null) || ! array_is_list($pagina['data'])) {
            $this->noDisponible();
        }

        return $pagina;
    }

    public function noDisponible(): never
    {
        throw new HttpResponseException(response()->json(['error' => [
            'codigo' => 'catalogo_no_disponible',
            'mensaje' => 'No se pudo consultar Catálogo.',
        ]], 503));
    }
}
