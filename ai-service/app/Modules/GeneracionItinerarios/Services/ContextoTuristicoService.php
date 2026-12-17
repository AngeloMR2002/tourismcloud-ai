<?php

namespace App\Modules\GeneracionItinerarios\Services;

use App\Auth\IdentidadVerificada;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class ContextoTuristicoService
{
    /** Cabecera que el gateway reconoce para no limitar por IP a ai-service (ver docker/gateway). */
    public const CABECERA_GATEWAY = 'X-Clave-Servicio';

    public function obtener(int $destinoId, Request $solicitud): array
    {
        return $this->contextoTurista($solicitud) + $this->obtenerCatalogo($destinoId);
    }

    /** Con empresa, un destino de otra empresa responde 404 en el catálogo y se rechaza como no disponible. */
    public function obtenerCatalogo(int $destinoId, ?string $organizacion = null): array
    {
        $catalogo = $this->origen('catalogo_url');
        $destino = $this->consultar($catalogo.'/api/catalogo/destinos/'.$destinoId,
            $organizacion === null ? [] : ['organizacion_id' => $organizacion], permitirAusencia: true);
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

    /** Destinos y categorías seleccionables; con empresa, solo los destinos de esa empresa. */
    public function opcionesCatalogo(?string $organizacion = null): array
    {
        return $this->consultar(
            $this->origen('catalogo_url').'/api/catalogo/atractivos/opciones',
            $organizacion === null ? [] : ['organizacion_id' => $organizacion],
        );
    }

    /**
     * Identidad que el middleware verificó a partir de la afirmación firmada.
     *
     * @return array{usuario_id: string, organizacion_id: ?string}
     */
    public function identidad(Request $solicitud): array
    {
        $identidad = $solicitud->attributes->get(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD);
        abort_unless($identidad instanceof IdentidadVerificada, 401);

        return ['usuario_id' => $identidad->identificador, 'organizacion_id' => $identidad->organizacion];
    }

    /**
     * El backend obtiene el contexto de itinerary-service y lo envía en el cuerpo firmado,
     * de modo que este servicio no necesita consultar al backend.
     */
    public function contextoTurista(Request $solicitud): array
    {
        $identidad = $this->identidad($solicitud);
        $datos = $solicitud->isJson() ? $solicitud->json('contexto') : null;
        abort_unless(is_array($datos) && array_key_exists('preferencias', $datos)
            && ($datos['preferencias'] === null || (is_array($datos['preferencias'])
                && ($datos['preferencias']['turista_id'] ?? null) === $identidad['usuario_id']))
            && is_array($datos['reglas_composicion'] ?? null), 503, 'El contexto del turista no está disponible.');

        return [
            'identidad' => $identidad,
            'preferencias' => $datos['preferencias'],
            'reglas_composicion' => $datos['reglas_composicion'],
        ];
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

    private function consultar(string $url, array $query = [], bool $permitirAusencia = false): ?array
    {
        try {
            $respuesta = LlamadaServicio::ejecutar('catalogo', 'GET', fn () => Http::acceptJson()->withoutRedirecting()
                ->withHeaders($this->cabeceraGateway($url))
                ->connectTimeout(3)->timeout(10)->get($url, $query));
        } catch (ConnectionException) {
            abort(503, 'No se pudo consultar el contexto turístico.');
        }

        if ($permitirAusencia && $respuesta->notFound()) {
            return null;
        }

        $datos = $respuesta->json('data');
        abort_unless($respuesta->ok() && is_array($datos) && ! array_is_list($datos), 503, 'No se pudo consultar el contexto turístico.');

        return $datos;
    }

    /** @return array<string, string> */
    private function cabeceraGateway(string $url): array
    {
        $clave = config('services.contexto_turistico.clave_gateway');

        return is_string($clave) && $clave !== '' && str_starts_with($url, 'https://')
            ? [self::CABECERA_GATEWAY => $clave]
            : [];
    }

    private function origen(string $clave): string
    {
        $url = config('services.contexto_turistico.'.$clave);
        $origen = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;
        abort_unless(is_array($origen)
            && ! isset($origen['user']) && ! isset($origen['pass']) && ! isset($origen['query']) && ! isset($origen['fragment'])
            && in_array($origen['path'] ?? '', ['', '/'], true)
            && (($origen['scheme'] ?? '') === 'https' || (
                ($origen['scheme'] ?? '') === 'http' && OrigenServicio::permiteHttp($origen['host'] ?? null)
            )), 503, 'El origen del contexto turístico no está configurado.');

        return rtrim($url, '/');
    }
}
