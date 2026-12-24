<?php

namespace App\Modules\Destinos\Services;

use App\Services\LlamadaServicio;
use App\Services\OrigenServicio;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use LogicException;
use SensitiveParameter;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ClienteCatalogoDestinos
{
    private const string RUTA = '/api/admin/destinos';

    private const array CAMPOS = ['nombre', 'pais', 'region', 'ciudad', 'descripcion', 'latitud', 'longitud', 'estado', 'operador_id', 'portada_carga', 'quitar_portada'];

    public function __construct(
        private readonly FirmadorDestinosCatalogo $firmador,
        private readonly AdaptadorDestinoCatalogo $adaptador,
    ) {}

    public function listar(Request $request, int $pagina = 1): array
    {
        if ($pagina < 1) {
            throw ValidationException::withMessages(['page' => 'La página solicitada no es válida.']);
        }

        return $this->enviar($request, 'GET', self::RUTA.'?page='.$pagina);
    }

    public function obtener(Request $request, string $id): array
    {
        return $this->registro($this->enviar($request, 'GET', self::RUTA.'/'.$this->identificador($id)));
    }

    public function crear(Request $request, array $datos): array
    {
        return $this->registro($this->enviar($request, 'POST', self::RUTA, $datos));
    }

    public function actualizar(Request $request, string $id, array $datos): array
    {
        return $this->registro($this->enviar($request, 'PATCH', self::RUTA.'/'.$this->identificador($id), $datos));
    }

    /** Sube la portada como carga temporal del catálogo y devuelve su identificador para `portada_carga`. */
    public function cargarPortada(Request $request, UploadedFile $archivo): string
    {
        $mime = $archivo->isValid() ? $archivo->getMimeType() : null;
        $bytes = $mime !== null ? file_get_contents($archivo->getPathname()) : false;
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || $bytes === false || strlen($bytes) > 5120 * 1024) {
            throw ValidationException::withMessages(['imagen_portada' => __('admin_destinations.invalid_field')]);
        }
        $datos = $this->enviar($request, 'POST', self::RUTA.'/cargas/portada', binario: $bytes, tipoContenido: $mime)['data'];
        if (! is_string($datos['id'] ?? null) || ! Str::isUuid($datos['id'])) {
            throw new HttpException(502, 'Catálogo devolvió una carga no válida.');
        }

        return $datos['id'];
    }

    public function establecerEstado(Request $request, string $id, string $estado): array
    {
        if (! in_array($estado, ['activo', 'inactivo'], true)) {
            throw ValidationException::withMessages(['estado' => 'El estado no es válido.']);
        }

        return $this->registro($this->enviar($request, 'PATCH', self::RUTA.'/'.$this->identificador($id).'/estado', ['estado' => $estado]));
    }

    private function registro(array $respuesta): array
    {
        $this->adaptador->convertir($respuesta['data']);

        return $respuesta['data'];
    }

    /** Firma los bytes exactos enviados. No reintenta escrituras tras un timeout. */
    private function enviar(#[SensitiveParameter] Request $request, string $metodo, string $ruta, #[SensitiveParameter] ?array $datos = null, #[SensitiveParameter] ?string $binario = null, string $tipoContenido = 'application/json'): array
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
            $respuesta = LlamadaServicio::ejecutar('catalogo', $metodo, fn () => Http::acceptJson()
                ->withToken($this->firmador->firmar($request, $metodo, $ruta, $tipoContenido, $cuerpo))
                ->withBody($cuerpo, $tipoContenido)
                ->connectTimeout($conexionTimeout)->timeout($timeout)->withoutRedirecting()
                ->withOptions(['verify' => true, 'http_errors' => false])->send($metodo, $origen.$ruta));
        } catch (ConnectionException|TransferException) {
            throw new HttpException(503, 'No se pudo comunicar con Catálogo. No se ha reintentado la operación; verifica el resultado antes de volver a enviarla.');
        }

        if ($respuesta->status() === 422) {
            $contenido = $this->decodificar($respuesta);
            $campos = $contenido['errors'] ?? [];
            $errores = [];
            if (is_array($campos)) {
                foreach (array_intersect(array_keys($campos), [...self::CAMPOS, 'imagen', 'page']) as $campo) {
                    $errores[in_array($campo, ['portada_carga', 'quitar_portada', 'imagen'], true) ? 'imagen_portada' : $campo] = __('admin_destinations.invalid_field');
                }
            }
            throw ValidationException::withMessages($errores ?: ['datos' => __('admin_destinations.invalid_data')]);
        }
        if ($respuesta->status() !== ($metodo === 'POST' ? 201 : 200)) {
            [$estado, $mensaje] = match ($respuesta->status()) {
                404 => [404, 'El destino no está disponible en Catálogo.'],
                403 => [403, 'Catálogo no permite realizar esta operación.'],
                503 => [503, 'Catálogo no está disponible temporalmente.'],
                401 => [502, 'No se pudo autenticar la comunicación con Catálogo.'],
                default => [502, 'Catálogo no pudo completar la operación.'],
            };
            throw new HttpException($estado, $mensaje);
        }
        $contenido = $this->decodificar($respuesta);
        if (! isset($contenido['data']) || ! is_array($contenido['data'])) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta no válida.');
        }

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
            throw ValidationException::withMessages(['destino_id' => 'El identificador de destino no es válido.']);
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
