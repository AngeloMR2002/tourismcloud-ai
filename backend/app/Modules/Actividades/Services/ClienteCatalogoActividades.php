<?php

namespace App\Modules\Actividades\Services;

use App\Services\LlamadaServicio;
use App\Services\OrigenServicio;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use JsonException;
use LogicException;
use SensitiveParameter;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ClienteCatalogoActividades
{
    private const string RUTA = '/api/operador/actividades';

    public function __construct(private readonly FirmadorIdentidadCatalogo $firmador) {}

    /**
     * Obtiene una página de destinos del catálogo público.
     *
     * @return array<string, mixed>
     */
    public function destinosPublicos(int $pagina = 1): array
    {
        if ($pagina < 1) {
            throw ValidationException::withMessages([
                'page' => 'La página solicitada no es válida.',
            ]);
        }

        return $this->consultarPublico(
            '/api/catalogo/destinos?page='.$pagina
        );
    }

    /**
     * Obtiene el listado público de actividades desde Catálogo.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function listarPublicas(array $filtros = []): array
    {
        $permitidos = [
            'buscar',
            'destino_id',
            'costo_min',
            'costo_max',
            'duracion_min',
            'duracion_max',
            'page',
        ];

        if (array_diff(array_keys($filtros), $permitidos) !== []) {
            throw ValidationException::withMessages([
                'filtros' => 'La consulta contiene parámetros no permitidos.',
            ]);
        }

        $query = http_build_query($filtros, '', '&', PHP_QUERY_RFC3986);

        return $this->consultarPublico(
            '/api/catalogo/actividades'.($query !== '' ? '?'.$query : '')
        );
    }

    /**
     * Obtiene el detalle público de una actividad.
     *
     * @return array<string, mixed>
     */
    public function obtenerPublica(mixed $id): array
    {
        return $this->consultarPublico(
            '/api/catalogo/actividades/'.$this->identificador($id)
        );
    }

    /**
     * Consulta un endpoint público de Catálogo sin JWT de operador.
     *
     * @return array<string, mixed>
     */
    private function consultarPublico(string $ruta): array
    {
        try {
            $respuesta = LlamadaServicio::ejecutar('catalogo', 'GET', fn () => Http::acceptJson()
                ->connectTimeout(config('catalogo.connect_timeout'))
                ->timeout(config('catalogo.timeout'))
                ->withoutRedirecting()
                ->withOptions([
                    'verify' => true,
                    'http_errors' => false,
                ])
                ->get($this->origen().$ruta));
        } catch (ConnectionException|TransferException) {
            throw new HttpException(
                503,
                'No se pudo comunicar con Catálogo.'
            );
        }

        if (! $respuesta->successful()) {
            $this->rechazarRespuesta($respuesta);
        }

        if ($respuesta->status() !== 200) {
            throw new HttpException(
                502,
                'Catálogo devolvió una respuesta inesperada.'
            );
        }

        $contenido = $this->decodificar($respuesta);

        if (! isset($contenido['data']) || ! is_array($contenido['data'])) {
            throw new HttpException(
                502,
                'Catálogo devolvió una respuesta no válida.'
            );
        }

        return $contenido['data'];
    }

    /** @param array<string, mixed> $filtros
     * @return array<string, mixed> Paginador remoto; sus enlaces deben reconstruirse en el monolito.
     */
    public function listarDelOperador(#[SensitiveParameter] Request $request, array $filtros = []): array
    {
        if (array_diff(array_keys($filtros), ['buscar', 'destino_id', 'estado', 'page']) !== []) {
            throw ValidationException::withMessages(['filtros' => 'La consulta contiene parámetros no permitidos.']);
        }

        foreach ($filtros as $valor) {
            if ($valor !== null && ! is_string($valor) && ! is_int($valor)) {
                throw ValidationException::withMessages(['filtros' => 'Los filtros deben contener valores escalares válidos.']);
            }
        }

        $query = http_build_query($filtros, '', '&', PHP_QUERY_RFC3986);

        return $this->enviar($request, 'GET', self::RUTA.($query === '' ? '' : '?'.$query));
    }

    /** @return array<int, array{id: string, nombre: string, estado: string}> */
    public function destinos(#[SensitiveParameter] Request $request): array
    {
        return $this->enviar($request, 'GET', self::RUTA.'/destinos');
    }

    /** @return array<int, array{id: string, nombre: string}> */
    public function categorias(#[SensitiveParameter] Request $request): array
    {
        return $this->enviar($request, 'GET', self::RUTA.'/categorias');
    }

    /** @return array<string, mixed> */
    public function obtener(#[SensitiveParameter] Request $request, mixed $id): array
    {
        return $this->enviar($request, 'GET', self::RUTA.'/'.$this->identificador($id));
    }

    /** @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function crear(#[SensitiveParameter] Request $request, #[SensitiveParameter] array $datos): array
    {
        return $this->enviar($request, 'POST', self::RUTA, $datos);
    }

    /** @param array<string, mixed> $datos
     * @return array<string, mixed>
     */
    public function actualizar(#[SensitiveParameter] Request $request, mixed $id, #[SensitiveParameter] array $datos): array
    {
        return $this->enviar($request, 'PATCH', self::RUTA.'/'.$this->identificador($id), $datos);
    }

    /** @return array<string, mixed> */
    public function subirPortada(
        Request $request,
        mixed $id,
        UploadedFile $archivo,
    ): array {
        $ruta = self::RUTA.'/'.$this->identificador($id).'/portada';

        $tipo = $archivo->getMimeType();

        if (! in_array($tipo, [
            'image/jpeg',
            'image/png',
            'image/webp',
        ], true)) {
            throw ValidationException::withMessages([
                'imagen_portada' => 'El formato de imagen no está permitido.',
            ]);
        }

        if (! $archivo->isValid()
            || $archivo->getSize() > 5 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'imagen_portada' => 'La imagen no es válida o supera los 5 MB.',
            ]);
        }

        $cuerpo = file_get_contents($archivo->getRealPath());

        if (! is_string($cuerpo)) {
            throw new LogicException('No se pudo leer la imagen.');
        }

        $token = $this->firmador->firmar(
            $request,
            'POST',
            $ruta,
            $tipo,
            $cuerpo,
        );

        try {
            // POST: LlamadaServicio no lo reintenta, así que el token firmado arriba se usa una sola vez.
            $respuesta = LlamadaServicio::ejecutar('catalogo', 'POST', fn () => Http::acceptJson()
                ->withToken($token)
                ->withBody($cuerpo, $tipo)
                ->connectTimeout(config('catalogo.connect_timeout'))
                ->timeout(config('catalogo.timeout'))
                ->withoutRedirecting()
                ->withOptions([
                    'verify' => true,
                    'http_errors' => false,
                ])
                ->post($this->origen().$ruta));
        } catch (ConnectionException|TransferException) {
            throw new HttpException(
                503,
                'No se pudo comunicar con Catálogo. No se ha reintentado la operación.'
            );
        }

        if (! $respuesta->successful()) {
            $this->rechazarRespuesta($respuesta);
        }

        if ($respuesta->status() !== 200) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta inesperada.');
        }

        $contenido = $this->decodificar($respuesta);

        if (! isset($contenido['data']) || ! is_array($contenido['data'])) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta no válida.');
        }

        return $contenido['data'];
    }

    /** @return array<string, mixed> */
    public function quitarPortada(Request $request, mixed $id): array
    {
        $ruta = self::RUTA.'/'.$this->identificador($id).'/portada';

        $token = $this->firmador->firmar(
            $request,
            'DELETE',
            $ruta,
            'application/json',
            ''
        );

        try {
            // DELETE: LlamadaServicio no lo reintenta, así que el token firmado arriba se usa una sola vez.
            $respuesta = LlamadaServicio::ejecutar('catalogo', 'DELETE', fn () => Http::acceptJson()
                ->withToken($token)
                ->withBody('', 'application/json')
                ->connectTimeout(config('catalogo.connect_timeout'))
                ->timeout(config('catalogo.timeout'))
                ->withoutRedirecting()
                ->withOptions([
                    'verify' => true,
                    'http_errors' => false,
                ])
                ->delete($this->origen().$ruta));
        } catch (ConnectionException|TransferException) {
            throw new HttpException(
                503,
                'No se pudo comunicar con Catálogo. No se ha reintentado la operación.'
            );
        }

        if (! $respuesta->successful()) {
            $this->rechazarRespuesta($respuesta);
        }

        if ($respuesta->status() !== 200) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta inesperada.');
        }

        $contenido = $this->decodificar($respuesta);

        if (! isset($contenido['data']) || ! is_array($contenido['data'])) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta no válida.');
        }

        return $contenido['data'];
    }

    public function eliminar(#[SensitiveParameter] Request $request, mixed $id): void
    {
        $this->enviar($request, 'DELETE', self::RUTA.'/'.$this->identificador($id));
    }

    /** @return array<string, mixed> */
    public function toggleEstado(#[SensitiveParameter] Request $request, mixed $id): array
    {
        return $this->enviar($request, 'PATCH', self::RUTA.'/'.$this->identificador($id).'/estado');
    }

    /**
     * No reintenta: un timeout de escritura no demuestra que la operación no se ejecutó.
     * Los datos se codifican una sola vez; no se reenvían cookies ni cabeceras del navegador.
     *
     * @param  array<string, mixed>|null  $datos
     * @return array<string, mixed>
     */
    private function enviar(
        #[SensitiveParameter] Request $request,
        string $metodo,
        string $destino,
        #[SensitiveParameter] ?array $datos = null,
    ): array {
        $origen = $this->origen();
        $timeout = config('catalogo.timeout');
        $conexionTimeout = config('catalogo.connect_timeout');

        if (! is_int($timeout) || $timeout < 1 || $timeout > 30
            || ! is_int($conexionTimeout) || $conexionTimeout < 1 || $conexionTimeout > $timeout) {
            throw new LogicException('Los tiempos de espera de Catálogo no son válidos.');
        }

        $cuerpo = $datos === null ? '' : $this->codificar($datos);
        $tipoContenido = 'application/json';
        try {
            $respuesta = LlamadaServicio::ejecutar('catalogo', $metodo, fn () => Http::acceptJson()
                ->withToken($this->firmador->firmar($request, $metodo, $destino, $tipoContenido, $cuerpo))
                ->withBody($cuerpo, $tipoContenido)
                ->connectTimeout($conexionTimeout)
                ->timeout($timeout)
                ->withoutRedirecting()
                ->withOptions(['verify' => true, 'http_errors' => false])
                ->send($metodo, $origen.$destino));
        } catch (ConnectionException|TransferException) {
            throw new HttpException(503, 'No se pudo comunicar con Catálogo. No se ha reintentado la operación.');
        }

        if (! $respuesta->successful()) {
            $this->rechazarRespuesta($respuesta);
        }

        $esperado = $metodo === 'DELETE' ? 204 : ($metodo === 'POST' ? 201 : 200);

        if ($respuesta->status() !== $esperado) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta inesperada.');
        }

        if ($esperado === 204) {
            return [];
        }

        $contenido = $this->decodificar($respuesta);

        if (! isset($contenido['data']) || ! is_array($contenido['data'])) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta no válida.');
        }

        return $contenido['data'];
    }

    private function origen(): string
    {
        $url = config('catalogo.url');
        $partes = is_string($url) ? parse_url($url) : false;

        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false || ! is_array($partes)
            || preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1
            || isset($partes['user']) || isset($partes['pass'])
            || isset($partes['query']) || isset($partes['fragment'])
            || ! in_array($partes['path'] ?? '', ['', '/'], true)
            || ! in_array($partes['scheme'] ?? '', ['http', 'https'], true)) {
            throw new LogicException('El origen configurado para Catálogo no es válido.');
        }

        if ($partes['scheme'] === 'http' && ! OrigenServicio::permiteHttp($partes['host'])) {
            throw new LogicException('Catálogo requiere HTTPS fuera del entorno local de pruebas.');
        }

        return rtrim($url, '/');
    }

    private function identificador(mixed $id): string
    {
        if (is_int($id)) {
            $id = (string) $id;
        }

        if (! is_string($id) || preg_match('/\A[1-9][0-9]{0,18}\z/D', $id) !== 1
            || (strlen($id) === 19 && strcmp($id, '9223372036854775807') > 0)) {
            throw ValidationException::withMessages(['actividad_id' => 'El identificador de actividad no es válido.']);
        }

        return $id;
    }

    /** @param array<string, mixed> $datos */
    private function codificar(#[SensitiveParameter] array $datos): string
    {
        if (array_intersect(array_keys($datos), ['_token', '_method', 'imagen_portada', 'quitar_portada']) !== []) {
            throw ValidationException::withMessages(['datos' => 'La petición JSON no admite campos de transporte ni portadas.']);
        }

        $this->validarTipos($datos);

        if (isset($datos['horarios']) && is_array($datos['horarios'])) {
            $datos['horarios'] = (object) $datos['horarios'];
        }

        try {
            $cuerpo = json_encode((object) $datos, JSON_THROW_ON_ERROR, 32);
        } catch (JsonException) {
            throw ValidationException::withMessages(['datos' => 'No se pudieron representar los datos como JSON.']);
        }

        if (strlen($cuerpo) > 65536) {
            throw new HttpException(413, 'El cuerpo excede el tamaño permitido por Catálogo.');
        }

        return $cuerpo;
    }

    private function validarTipos(#[SensitiveParameter] mixed $valor, int $profundidad = 0): void
    {
        if ($profundidad > 32 || is_float($valor) || is_object($valor) || is_resource($valor)) {
            throw ValidationException::withMessages(['datos' => 'Los datos contienen tipos no admitidos. Envía los decimales como cadenas.']);
        }

        if (is_array($valor)) {
            foreach ($valor as $elemento) {
                $this->validarTipos($elemento, $profundidad + 1);
            }
        }
    }

    /** @return array<string, mixed> */
    private function decodificar(#[SensitiveParameter] Response $respuesta): array
    {
        $tipo = strtolower(trim(explode(';', $respuesta->header('Content-Type'))[0]));

        try {
            $contenido = json_decode($respuesta->body(), true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta no válida.');
        }

        if ($tipo !== 'application/json' || ! is_array($contenido) || array_is_list($contenido)) {
            throw new HttpException(502, 'Catálogo devolvió una respuesta no válida.');
        }

        return $contenido;
    }

    private function rechazarRespuesta(#[SensitiveParameter] Response $respuesta): never
    {
        if ($respuesta->status() === 422) {
            $contenido = $this->decodificar($respuesta);
            $campos = $contenido['error']['campos'] ?? [];
            $errores = [];

            if (is_array($campos)) {
                foreach (array_keys($campos) as $campo) {
                    if (is_string($campo) && preg_match('/\A(?:datos|filtros|actividad_id|destino_id|nombre|descripcion|costo|duracion_estimada_min|latitud|longitud|estado|buscar|page|imagen_portada|categorias(?:\.[0-9]+)?|horarios(?:\.(?:lunes|martes|miercoles|jueves|viernes|sabado|domingo)(?:\.(?:abre|cierra))?)?)\z/D', $campo) === 1) {
                        $errores[$campo] = 'Revisa el valor enviado para este campo.';
                    }
                }
            }

            throw ValidationException::withMessages($errores ?: ['datos' => 'Catálogo rechazó los datos enviados.']);
        }

        if ($respuesta->status() === 403) {
            throw new AuthorizationException('Catálogo no permite realizar esta operación.');
        }

        [$estado, $mensaje] = match ($respuesta->status()) {
            400 => [400, 'Catálogo rechazó el cuerpo de la petición.'],
            404 => [404, 'La actividad no está disponible en Catálogo.'],
            409 => [409, 'La actividad cambió durante la operación. Recarga la página antes de continuar.'],
            413 => [413, 'La petición excede el tamaño permitido por Catálogo.'],
            415 => [415, 'Catálogo no admite el tipo de contenido enviado.'],
            503 => [503, 'Catálogo no está disponible temporalmente.'],
            401 => [502, 'No se pudo autenticar la comunicación con Catálogo.'],
            default => [502, 'Catálogo no pudo completar la operación.'],
        };

        throw new HttpException($estado, $mensaje);
    }
}
