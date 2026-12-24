<?php

namespace App\Modules\Valoraciones\Services;

use App\Services\LlamadaServicio;
use App\Services\OrigenServicio;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use JsonException;
use LogicException;
use SensitiveParameter;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ClienteCatalogoValoraciones
{
    private const array CAMPOS = ['puntuacion', 'comentario'];

    public function __construct(private readonly FirmadorValoracionesCatalogo $firmador, private readonly AdaptadorValoracionCatalogo $adaptador) {}

    public function detalle(string $tipo, string $id): array
    {
        $datos = $this->adaptador->detalle($this->enviar(null, 'GET', '/api/catalogo/valoraciones/'.$this->tipo($tipo).'/'.$this->identificador($id), firmada: false)['data']);
        if ($datos['valorable_type'] !== $tipo || (string) $datos['valorable_id'] !== $id) {
            throw new HttpException(502, 'Catálogo devolvió otro recurso.');
        }

        return $datos;
    }

    public function resumenes(string $tipo, array $ids): array
    {
        if (count($ids) < 1 || count($ids) > 100) {
            throw new LogicException('Consulta de resúmenes fuera del límite.');
        }
        $ids = array_map(fn ($id): string => $this->identificador((string) $id), $ids);
        $ruta = '/api/catalogo/valoraciones/resumenes?'.http_build_query(['tipo' => $this->tipo($tipo), 'ids' => array_values(array_unique($ids))], '', '&', PHP_QUERY_RFC3986);
        $datos = $this->enviar(null, 'GET', $ruta, firmada: false)['data'];
        if (! is_array($datos) || ! array_is_list($datos)) {
            throw new HttpException(502, 'Resumen no válido.');
        }
        foreach ($datos as $resumen) {
            if (! is_array($resumen) || ($resumen['valorable_type'] ?? null) !== $tipo || ! in_array($resumen['valorable_id'] ?? null, $ids, true)) {
                throw new HttpException(502, 'Resumen no válido.');
            }
            $this->adaptador->resumen($resumen);
        }

        return $datos;
    }

    public function guardar(Request $request, string $tipo, string $id, array $datos): array
    {
        $respuesta = $this->enviar($request, 'PUT', '/api/usuario/valoraciones/'.$this->tipo($tipo).'/'.$this->identificador($id), $datos);
        $this->adaptador->convertir($respuesta['data']);
        $this->validarPropia($request, $tipo, $id, $respuesta['data']);

        return $respuesta;
    }

    public function eliminar(Request $request, string $id): void
    {
        $moderacion = $request->user('web')?->isAdmin() === true;
        $this->enviar($request, 'DELETE', '/api/'.($moderacion ? 'moderacion' : 'usuario').'/valoraciones/'.$this->identificador($id));
    }

    public function propia(Request $request, string $tipo, string $id): ?array
    {
        $datos = $this->enviar($request, 'GET', '/api/usuario/valoraciones/'.$this->tipo($tipo).'/'.$this->identificador($id).'/mia')['data'];
        if ($datos !== null) {
            $this->adaptador->convertir($datos);
            $this->validarPropia($request, $tipo, $id, $datos);
        }

        return $datos;
    }

    private function tipo(string $tipo): string
    {
        if (! in_array($tipo, ['atractivo', 'establecimiento'], true)) {
            throw new LogicException('Tipo de valoración no admitido.');
        }

        return $tipo;
    }

    private function validarPropia(Request $request, string $tipo, string $id, array $datos): void
    {
        if ($datos['valorable_type'] !== $tipo || (string) $datos['valorable_id'] !== $id
            || (string) $datos['usuario_id'] !== (string) $request->user('web')->getAuthIdentifier()) {
            throw new HttpException(502, 'Catálogo devolvió una valoración ajena a la petición.');
        }
    }

    /** Firma los bytes exactos enviados. No reintenta escrituras tras un timeout. */
    private function enviar(#[SensitiveParameter] ?Request $request, string $metodo, string $ruta, #[SensitiveParameter] ?array $datos = null, bool $firmada = true, ?string $binario = null, string $tipoContenido = 'application/json'): array
    {
        $origen = $this->origen();
        $timeout = config('catalogo.timeout');
        $conexionTimeout = config('catalogo.connect_timeout');
        if (! is_int($timeout) || $timeout < 1 || $timeout > 30
            || ! is_int($conexionTimeout) || $conexionTimeout < 1 || $conexionTimeout > $timeout) {
            throw new LogicException('Los tiempos de espera de Catálogo no son válidos.');
        }
        if ($datos !== null && array_diff(array_keys($datos), self::CAMPOS) !== []) {
            throw ValidationException::withMessages(['datos' => 'La petición contiene campos no permitidos.']);
        }
        try {
            $cuerpo = $binario ?? ($datos === null ? '' : json_encode((object) $datos, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            throw ValidationException::withMessages(['datos' => 'No se pudieron representar los datos como JSON.']);
        }
        try {
            $respuesta = LlamadaServicio::ejecutar('catalogo', $metodo, function () use ($firmada, $request, $metodo, $ruta, $tipoContenido, $cuerpo, $conexionTimeout, $timeout, $origen) {
                $token = $firmada ? $this->firmador->firmar($request, $metodo, $ruta, $tipoContenido, $cuerpo) : null;
                $peticion = Http::acceptJson()->withBody($cuerpo, $tipoContenido)
                    ->connectTimeout($conexionTimeout)->timeout($timeout)->withoutRedirecting()
                    ->withOptions(['verify' => true, 'http_errors' => false]);
                if ($token !== null) {
                    $peticion->withToken($token);
                }

                return $peticion->send($metodo, $origen.$ruta);
            });
        } catch (ConnectionException|TransferException) {
            throw new HttpException(503, 'No se pudo comunicar con Catálogo. No se ha reintentado la operación; verifica el resultado antes de volver a enviarla.');
        }

        if ($respuesta->status() === 422) {
            $contenido = $this->decodificar($respuesta);
            $campos = $contenido['errors'] ?? [];
            $errores = [];
            if (is_array($campos)) {
                foreach (array_keys($campos) as $campo) {
                    if (! is_string($campo) || preg_match('/\A(?:puntuacion|comentario)\z/D', $campo) !== 1) {
                        continue;
                    }
                    $errores[$campo] = __('reviews.invalid_field');
                }
            }
            throw ValidationException::withMessages($errores ?: ['datos' => __('reviews.invalid_data')]);
        }
        $esperado = $metodo === 'DELETE' ? 204 : ($metodo === 'POST' ? 201 : 200);
        if (! ($metodo === 'PUT' && in_array($respuesta->status(), [200, 201], true)) && $respuesta->status() !== $esperado) {
            [$estado, $mensaje] = match ($respuesta->status()) {
                404 => [404, 'La ruta no está disponible en Catálogo.'],
                403 => [403, 'Catálogo no permite realizar esta operación.'],
                503 => [503, 'Catálogo no está disponible temporalmente.'],
                401 => [502, 'No se pudo autenticar la comunicación con Catálogo.'],
                default => [502, 'Catálogo no pudo completar la operación.'],
            };
            throw new HttpException($estado, $mensaje);
        }
        if ($esperado === 204) {
            return [];
        }
        $contenido = $this->decodificar($respuesta);
        if (! array_key_exists('data', $contenido) || (! is_array($contenido['data']) && ! ($metodo === 'GET' && str_ends_with($ruta, '/mia') && $contenido['data'] === null))) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta no válida.');
        }

        $contenido['creada'] = $respuesta->status() === 201;

        return $contenido;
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

    private function identificador(string $id): string
    {
        if (preg_match('/\A[1-9][0-9]{0,18}\z/D', $id) !== 1
            || (strlen($id) === 19 && strcmp($id, '9223372036854775807') > 0)) {
            throw ValidationException::withMessages(['valorable_id' => 'El identificador de ruta no es válido.']);
        }

        return $id;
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
