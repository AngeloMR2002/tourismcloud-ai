<?php

namespace App\Modules\GeneracionItinerarios\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class ContextoTuristicoService
{
    public function obtener(int $destinoId, Request $solicitud): array
    {
        return $this->contextoTurista($solicitud) + $this->obtenerCatalogo($destinoId);
    }

    public function obtenerCatalogo(int $destinoId): array
    {
        $catalogo = $this->origen('catalogo_url');
        $destino = $this->consultar($catalogo.'/api/catalogo/destinos/'.$destinoId, permitirAusencia: true);
        if ((string) ($destino['id'] ?? '') !== (string) $destinoId || ($destino['estado'] ?? null) !== 'activo') {
            throw ValidationException::withMessages(['destino_id' => 'El destino no está disponible.']);
        }

        return [
            'destino' => $destino,
            'atractivos' => $this->listar($catalogo, 'atractivos', $destinoId, conDetalle: true),
            'actividades' => $this->listar($catalogo, 'actividades', $destinoId),
            'rutas' => $this->listar($catalogo, 'rutas', $destinoId),
        ];
    }

    public function establecimientosDelDestino(int $destinoId): array
    {
        return $this->listar($this->origen('catalogo_url'), 'establecimientos', $destinoId, conDetalle: true);
    }

    /** @param list<int> $ids */
    public function verificarCategorias(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $opciones = $this->opcionesCatalogo();
        $categorias = $opciones['categorias'] ?? null;
        abort_unless(is_array($categorias) && array_is_list($categorias), 503, 'No se pudieron consultar las categorías de interés.');

        $existentes = [];
        foreach ($categorias as $categoria) {
            abort_unless(is_array($categoria) && $this->idValido($categoria['id'] ?? null), 503, 'No se pudieron consultar las categorías de interés.');
            $existentes[(string) $categoria['id']] = true;
        }

        $errores = [];
        foreach ($ids as $indice => $id) {
            if (! isset($existentes[$id])) {
                $errores["categorias_interes.$indice"] = 'La categoría de interés seleccionada no existe en el catálogo.';
            }
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }

    public function opcionesCatalogo(): array
    {
        return $this->consultar($this->origen('catalogo_url').'/api/catalogo/atractivos/opciones');
    }

    public function contextoTurista(Request $solicitud): array
    {
        $datos = $this->consultarBackend($solicitud, '/api/ia/contexto-turista');
        $identidad = $datos['identidad'] ?? null;
        abort_unless(is_array($identidad) && $this->idValido($identidad['usuario_id'] ?? null)
            && array_key_exists('organizacion_id', $identidad)
            && ($identidad['organizacion_id'] === null || $this->idValido($identidad['organizacion_id']))
            && array_key_exists('preferencias', $datos)
            && ($datos['preferencias'] === null || (is_array($datos['preferencias'])
                && ($datos['preferencias']['turista_id'] ?? null) === (string) $identidad['usuario_id']))
            && is_array($datos['reglas_composicion'] ?? null), 503, 'El contexto del turista no está disponible.');

        return [
            'identidad' => $identidad,
            'preferencias' => $datos['preferencias'],
            'reglas_composicion' => $datos['reglas_composicion'],
        ];
    }

    public function verificarAdministrador(Request $solicitud): void
    {
        $datos = $this->consultarBackend($solicitud, '/api/ia/contexto-administrador');
        abort_unless(($datos['rol'] ?? null) === 'administrador' && $this->idValido($datos['usuario_id'] ?? null), 403);
    }

    private function consultarBackend(Request $solicitud, string $ruta): array
    {
        $nombre = config('services.contexto_turistico.backend_cookie');
        abort_unless(is_string($nombre) && preg_match('/\A[A-Za-z0-9_-]+\z/', $nombre), 503);

        // Laravel puede haber descartado la cookie cifrada con la clave del backend.
        $patron = '/(?:^|;\s*)'.preg_quote($nombre, '/').'=([^;\s,]+)(?:;|$)/';
        abort_unless(preg_match($patron, (string) $solicitud->header('Cookie'), $cookie) === 1, 401);

        return $this->consultar(
            $this->origen('backend_url').$ruta,
            headers: ['Cookie' => $nombre.'='.$cookie[1]],
        );
    }

    private function listar(string $origen, string $recurso, int $destinoId, bool $conDetalle = false): array
    {
        $url = $origen.'/api/catalogo/'.$recurso;
        $candidatos = [];
        $pagina = 1;
        do {
            $datos = $this->consultar($url, ['destino_id' => $destinoId, 'page' => $pagina]);
            abort_unless(($datos['current_page'] ?? null) === $pagina
                && is_int($datos['last_page'] ?? null) && $datos['last_page'] >= $pagina
                && is_array($datos['data'] ?? null) && array_is_list($datos['data']),
                503, 'Paginación inválida en el catálogo turístico.');

            foreach ($datos['data'] as $fila) {
                abort_unless(is_array($fila) && $this->idValido($fila['id'] ?? null), 503, 'Candidato inválido en el catálogo turístico.');
                if (! $this->esCandidato($fila, $destinoId)) {
                    continue;
                }

                $id = (string) $fila['id'];
                if ($conDetalle) {
                    $fila = $this->consultar($url.'/'.$id, permitirAusencia: true);
                    if ($fila === null || (string) ($fila['id'] ?? '') !== $id || ! $this->esCandidato($fila, $destinoId)) {
                        continue;
                    }
                }
                $candidatos[$id] = $fila;
            }
            $pagina++;
        } while ($pagina <= $datos['last_page']);

        return array_values($candidatos);
    }

    private function esCandidato(array $fila, int $destinoId): bool
    {
        return (string) ($fila['destino_id'] ?? '') === (string) $destinoId && ($fila['estado'] ?? null) === 'activo';
    }

    private function idValido(mixed $id): bool
    {
        return (is_int($id) || is_string($id))
            && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
    }

    private function consultar(string $url, array $query = [], array $headers = [], bool $permitirAusencia = false): ?array
    {
        try {
            $respuesta = Http::acceptJson()->withHeaders($headers)->withoutRedirecting()
                ->connectTimeout(3)->timeout(10)->get($url, $query);
        } catch (ConnectionException) {
            abort(503, 'No se pudo consultar el contexto turístico.');
        }

        if ($permitirAusencia && $respuesta->notFound()) {
            return null;
        }
        if ($headers !== [] && in_array($respuesta->status(), [401, 403], true)) {
            abort($respuesta->status());
        }

        $datos = $respuesta->json('data');
        abort_unless($respuesta->ok() && is_array($datos) && ! array_is_list($datos), 503, 'No se pudo consultar el contexto turístico.');

        return $datos;
    }

    private function origen(string $clave): string
    {
        $url = config('services.contexto_turistico.'.$clave);
        $origen = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;
        abort_unless(is_array($origen)
            && ! isset($origen['user']) && ! isset($origen['pass']) && ! isset($origen['query']) && ! isset($origen['fragment'])
            && in_array($origen['path'] ?? '', ['', '/'], true)
            && (($origen['scheme'] ?? '') === 'https' || (
                ($origen['scheme'] ?? '') === 'http' && app()->environment(['local', 'testing'])
                && in_array($origen['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)
            )), 503, 'El origen del contexto turístico no está configurado.');

        return rtrim($url, '/');
    }
}
