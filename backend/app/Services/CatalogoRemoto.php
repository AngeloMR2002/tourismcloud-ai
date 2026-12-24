<?php

namespace App\Services;

use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use JsonException;
use LogicException;
use SensitiveParameter;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CatalogoRemoto
{
    public function __construct(private readonly FirmadorConsultaCatalogo $firmador) {}

    public function todos(string $tipo, array $filtros = []): Collection
    {
        $filtros = $this->conEmpresaDelPortal($filtros);
        $clave = '_catalogo.'.hash('sha256', json_encode([$tipo, $filtros]));
        $request = request();
        if ($request->attributes->has($clave)) {
            return $request->attributes->get($clave);
        }
        $datos = collect();
        $pagina = 1;
        do {
            if (! in_array($tipo, ['destino', 'categoria', 'atractivo', 'actividad', 'establecimiento', 'ruta'], true)) {
                throw new LogicException('Tipo de catálogo inválido.');
            }
            $publica = $tipo === 'destino' && ($request->user('web') === null || (! isset($filtros['ids']) && ! empty($filtros['activos'])));
            $ruta = $publica ? '/api/catalogo/destinos' : '/api/consulta-catalogo/'.$tipo;
            $ruta .= '?'.http_build_query($filtros + ['page' => $pagina], '', '&', PHP_QUERY_RFC3986);
            $respuesta = $this->enviar($publica ? null : $request, 'GET', $ruta, firmada: ! $publica)['data'];
            if (! is_array($respuesta['data'] ?? null) || ! is_int($respuesta['last_page'] ?? null) || ($respuesta['current_page'] ?? null) !== $pagina || $respuesta['last_page'] < 1) {
                throw new HttpException(502, 'Paginación de catálogo inválida.');
            }
            foreach ($respuesta['data'] as $fila) {
                $datos->push($this->convertir($fila, $tipo));
            }
            $pagina++;
        } while ($pagina <= $respuesta['last_page']);
        if (isset($filtros['activos']) && $filtros['activos']) {
            $datos = $datos->where('estado', 'activo')->values();
        }
        $request->attributes->set($clave, $datos);

        return $datos;
    }

    /**
     * Los listados generales se limitan a la empresa del portal (o a la del personal). Una búsqueda por
     * ids o por destino no se limita: un itinerario o un favorito puede ser de otra empresa.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function conEmpresaDelPortal(array $filtros): array
    {
        $empresa = app(PortalActual::class)->organizacionId();

        if ($empresa === null || isset($filtros['ids']) || isset($filtros['destino_id']) || isset($filtros['organizacion_id'])) {
            return $filtros;
        }

        return $filtros + ['organizacion_id' => $empresa];
    }

    public function porIds(string $tipo, iterable $ids, array $filtros = []): Collection
    {
        $resultado = collect();
        foreach (collect($ids)->filter()->map(fn ($id) => (string) $id)->unique()->values()->chunk(100) as $grupo) {
            $resultado = $resultado->concat($this->todos($tipo, ['ids' => $grupo->all()] + $filtros));
        }

        return $resultado->keyBy('id');
    }

    public function destinosDe(iterable $itinerarios): void
    {
        $grupo = collect($itinerarios);
        $destinos = $this->porIds('destino', $grupo->pluck('destino_id'));
        foreach ($grupo as $itinerario) {
            $itinerario->setRelation('destino', $destinos->get($itinerario->destino_id));
        }
    }

    private function convertir(mixed $datos, string $tipo): RecursoCatalogo
    {
        if (! is_array($datos) || ! is_scalar($datos['id'] ?? null) || preg_match('/\A[1-9][0-9]{0,18}\z/D', (string) $datos['id']) !== 1 || ! is_string($datos['nombre'] ?? null)) {
            throw new HttpException(502, 'Recurso de catálogo inválido.');
        }
        $datos['tipo_catalogo'] = $tipo;
        foreach (['categorias', 'paradas'] as $campo) {
            $datos[$campo] = collect($datos[$campo] ?? [])->map(fn ($fila) => new RecursoCatalogo($fila));
        }
        if (isset($datos['destino'])) {
            $datos['destino'] = new RecursoCatalogo($datos['destino']);
        }
        $datos += ['horarios' => [], 'portada_url' => null, 'duracion_estimada_min' => null, 'distancia_km' => null, 'imagen_portada' => null];
        if ($datos['portada_url'] !== null) {
            $url = parse_url($datos['portada_url']);
            $base = parse_url((string) config('catalogo.url_publica'));
            if (! is_array($url) || ! filter_var($datos['portada_url'], FILTER_VALIDATE_URL) || isset($url['user']) || isset($url['pass'])
                || (($url['scheme'] ?? '') !== 'https' && ! (($url['scheme'] ?? '') === ($base['scheme'] ?? '') && ($url['host'] ?? '') === ($base['host'] ?? '') && ($url['port'] ?? null) === ($base['port'] ?? null)))) {
                throw new HttpException(502, 'URL de catálogo inválida.');
            }
        }

        return new RecursoCatalogo($datos);
    }

    private function enviar(?Request $request, string $metodo, string $ruta, bool $firmada = true): array
    {
        if ($metodo !== 'GET') {
            throw new LogicException('Solo se permiten consultas de catálogo.');
        }
        $origen = $this->origen();
        $timeout = config('catalogo.timeout');
        $conexion = config('catalogo.connect_timeout');
        if (! is_int($timeout) || $timeout < 1 || $timeout > 30 || ! is_int($conexion) || $conexion < 1 || $conexion > $timeout) {
            throw new LogicException('Tiempos de espera inválidos.');
        }
        try {
            $respuesta = LlamadaServicio::ejecutar('catalogo', 'GET', function () use ($firmada, $request, $ruta, $timeout, $conexion, $origen) {
                $token = $firmada ? $this->firmador->firmar($request, 'GET', $ruta, 'application/json', '') : null;
                $peticion = Http::acceptJson()->withBody('', 'application/json')->timeout($timeout)->connectTimeout($conexion)->withoutRedirecting()->withOptions(['verify' => true, 'http_errors' => false]);
                if ($token !== null) {
                    $peticion->withToken($token);
                }

                return $peticion->get($origen.$ruta);
            });
        } catch (ConnectionException|TransferException) {
            throw new HttpException(503, 'No se pudo consultar Catálogo.');
        }
        if ($respuesta->status() !== 200) {
            throw new HttpException(match ($respuesta->status()) {
                403 => 403, 404 => 404, 422 => 422, 503 => 503, default => 502
            }, 'Catálogo no pudo completar la consulta.');
        }
        $datos = $this->decodificar($respuesta);
        if (! is_array($datos['data'] ?? null)) {
            throw new HttpException(502, 'Respuesta de catálogo inválida.');
        }

        return $datos;
    }

    private function origen(): string
    {
        $url = config('catalogo.url');
        $partes = is_string($url) ? parse_url($url) : false;
        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false || ! is_array($partes)
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1
            || isset($partes['user']) || isset($partes['pass']) || isset($partes['query']) || isset($partes['fragment'])
            || ! in_array($partes['path'] ?? '', ['', '/'], true)
            || ! in_array($partes['scheme'] ?? '', ['http', 'https'], true)) {
            throw new LogicException('El origen configurado para Catálogo no es válido.');
        }
        if ($partes['scheme'] === 'http' && ! OrigenServicio::permiteHttp($partes['host'])) {
            throw new LogicException('Catálogo requiere HTTPS fuera del entorno local de pruebas.');
        }

        return rtrim($url, '/');
    }

    private function decodificar(#[SensitiveParameter] Response $respuesta): array
    {
        try {
            $contenido = json_decode($respuesta->body(), true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta no válida.');
        }
        if (strtolower(trim(explode(';', $respuesta->header('Content-Type'))[0])) !== 'application/json'
            || ! is_array($contenido) || array_is_list($contenido)) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta no válida.');
        }

        return $contenido;
    }
}
