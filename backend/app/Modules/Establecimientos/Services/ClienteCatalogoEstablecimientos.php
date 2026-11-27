<?php

namespace App\Modules\Establecimientos\Services;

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

final class ClienteCatalogoEstablecimientos
{
    private const string RUTA = '/api/proveedor/establecimientos';

    private const array CAMPOS = ['destino_id', 'nombre', 'descripcion', 'tipo', 'direccion', 'rango_precio', 'latitud', 'longitud', 'estado', 'categorias', 'horarios', 'portada_carga', 'galeria_cargas', 'eliminar_imagenes'];

    public function __construct(
        private readonly FirmadorEstablecimientosCatalogo $firmador,
        private readonly AdaptadorEstablecimientoCatalogo $adaptador,
    ) {}

    public function listar(Request $request, array $filtros = []): array
    {
        return $this->enviar($request, 'GET', self::RUTA.$this->query($filtros, ['destino_id', 'tipo', 'rango_precio', 'busqueda', 'page']));
    }

    public function listarPublicos(array $filtros): array
    {
        return $this->enviar(null, 'GET', '/api/catalogo/establecimientos'.$this->query($filtros, ['destino_id', 'categoria_id', 'busqueda', 'tipo', 'rango_precio', 'por_pagina', 'page']), firmada: false)['data'];
    }

    public function obtenerPublico(string $id): array
    {
        return $this->registro($this->enviar(null, 'GET', '/api/catalogo/establecimientos/'.$this->identificador($id), firmada: false));
    }

    public function opciones(?Request $request = null): array
    {
        $ruta = $request === null ? '/api/catalogo/establecimientos/opciones' : self::RUTA.'/opciones';
        $respuesta = $this->enviar($request, 'GET', $ruta, firmada: $request !== null)['data'];

        return $this->adaptador->opciones($respuesta);
    }

    public function cargar(Request $request, UploadedFile $archivo, string $tipo): string
    {
        if (! in_array($tipo, ['portada', 'galeria'], true) || ! $archivo->isValid()) {
            throw ValidationException::withMessages(['imagen_portada' => __('provider_places.invalid_field')]);
        }
        $mime = $archivo->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/avif'], true)) {
            throw ValidationException::withMessages([$tipo === 'portada' ? 'imagen_portada' : 'galeria' => __('provider_places.invalid_field')]);
        }
        $bytes = file_get_contents($archivo->getPathname());
        if ($bytes === false || strlen($bytes) > 2000 * 1024) {
            throw ValidationException::withMessages([$tipo === 'portada' ? 'imagen_portada' : 'galeria' => __('provider_places.invalid_field')]);
        }
        $datos = $this->enviar($request, 'POST', self::RUTA.'/cargas/'.$tipo, binario: $bytes, tipoContenido: $mime)['data'];
        if (! is_string($datos['id'] ?? null) || ! Str::isUuid($datos['id'])) {
            throw new HttpException(502, 'Catálogo devolvió una carga no válida.');
        }

        return $datos['id'];
    }

    public function eliminar(Request $request, string $id): void
    {
        $this->enviar($request, 'DELETE', self::RUTA.'/'.$this->identificador($id));
    }

    public function eliminarImagen(Request $request, string $id, string $imagen): void
    {
        $this->enviar($request, 'DELETE', self::RUTA.'/'.$this->identificador($id).'/imagenes/'.$this->identificador($imagen));
    }

    private function query(array $filtros, array $permitidos): string
    {
        if (array_diff(array_keys($filtros), $permitidos) !== []) {
            throw ValidationException::withMessages(['filtros' => __('provider_places.invalid_data')]);
        }
        $query = http_build_query(array_filter($filtros, fn ($valor) => $valor !== null && $valor !== ''), '', '&', PHP_QUERY_RFC3986);

        return $query === '' ? '' : '?'.$query;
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
                    if (! is_string($campo) || preg_match('/\A(?:destino_id|nombre|descripcion|tipo|direccion|rango_precio|latitud|longitud|estado|categorias(?:\.[0-9]+)?|horarios(?:\.(?:lunes|martes|miercoles|jueves|viernes|sabado|domingo)(?:\.(?:abre|cierra))?)?|eliminar_imagenes(?:\.[0-9]+)?|portada_carga|galeria_cargas(?:\.[0-9]+)?|imagen|page)\z/D', $campo) !== 1) {
                        continue;
                    }
                    $campo = match (true) {
                        $campo === 'portada_carga' => 'imagen_portada',
                        str_starts_with($campo, 'galeria_cargas') => 'galeria',
                        $campo === 'imagen' => str_ends_with($ruta, '/galeria') ? 'galeria' : 'imagen_portada',
                        default => $campo,
                    };
                    $errores[$campo] = __('provider_places.invalid_field');
                }
            }
            throw ValidationException::withMessages($errores ?: ['datos' => __('provider_places.invalid_data')]);
        }
        $esperado = $metodo === 'DELETE' ? 204 : ($metodo === 'POST' ? 201 : 200);
        if ($respuesta->status() !== $esperado) {
            [$estado, $mensaje] = match ($respuesta->status()) {
                404 => [404, 'El establecimiento no está disponible en Catálogo.'],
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
            throw ValidationException::withMessages(['establecimiento_id' => 'El identificador de establecimiento no es válido.']);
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
