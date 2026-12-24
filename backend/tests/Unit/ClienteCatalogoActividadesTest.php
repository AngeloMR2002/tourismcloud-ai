<?php

namespace Tests\Unit;

use App\Modules\Actividades\Services\ClienteCatalogoActividades;
use App\Modules\Actividades\Services\FirmadorIdentidadCatalogo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Client\Request as PeticionSaliente;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ClienteCatalogoActividadesTest extends CatalogoAisladoTestCase
{
    #[DataProvider('operaciones')]
    public function test_envia_metodo_uri_cuerpo_y_jwt_coherentes(string $metodoCliente, string $metodo, string $sufijo, string $cuerpo, int $estado): void
    {
        $uri = '/api/operador/actividades'.$sufijo;
        $opcionesEnviadas = [];
        Http::fake(['https://catalogo.test'.$uri => static function (PeticionSaliente $request, array $opciones) use (&$opcionesEnviadas, $estado) {
            $opcionesEnviadas = $opciones;

            return Http::response($estado === 204 ? '' : ['data' => ['id' => '7', 'costo' => '12.30']], $estado);
        }]);
        $request = $this->peticion($this->operador());
        $cliente = $this->cliente();
        $resultado = match ($metodoCliente) {
            'listarDelOperador' => $cliente->listarDelOperador($request, ['buscar' => 'Paseo cultural', 'page' => '2']),
            'crear' => $cliente->crear($request, ['costo' => '12.30', 'nombre' => '  Paseo  ', 'categorias' => [], 'desconocido' => true]),
            'actualizar' => $cliente->actualizar($request, '7', ['costo' => '0.01']),
            default => $cliente->{$metodoCliente}($request, '7'),
        };

        self::assertSame($estado === 204 ? null : ['id' => '7', 'costo' => '12.30'], $resultado);
        Http::assertSentCount(1);
        Http::assertSent(function (PeticionSaliente $saliente) use ($metodo, $uri, $cuerpo, $opcionesEnviadas): bool {
            self::assertSame($metodo, $saliente->method());
            self::assertSame('https://catalogo.test'.$uri, $saliente->url());
            self::assertSame($cuerpo, $saliente->body());
            self::assertSame(['application/json'], $saliente->header('Content-Type'));
            self::assertFalse($saliente->hasHeader('Cookie'));
            self::assertFalse($saliente->hasHeader('X-HTTP-METHOD-OVERRIDE'));
            $token = substr($saliente->header('Authorization')[0], 7);
            $afirmacion = $this->decodificar($token);
            self::assertSame('42', $afirmacion->sub);
            self::assertSame($metodo, $afirmacion->method);
            self::assertSame($uri, $afirmacion->target);
            self::assertSame('application/json', $afirmacion->content_type);
            self::assertSame(hash('sha256', $saliente->body()), $afirmacion->body_sha256);
            self::assertFalse($opcionesEnviadas['allow_redirects']);
            self::assertTrue($opcionesEnviadas['verify']);
            self::assertSame(10, $opcionesEnviadas['timeout']);
            self::assertSame(3, $opcionesEnviadas['connect_timeout']);

            return true;
        });
    }

    public static function operaciones(): iterable
    {
        yield ['listarDelOperador', 'GET', '?buscar=Paseo%20cultural&page=2', '', 200];
        yield ['obtener', 'GET', '/7', '', 200];
        yield ['crear', 'POST', '', '{"costo":"12.30","nombre":"  Paseo  ","categorias":[],"desconocido":true}', 201];
        yield ['actualizar', 'PATCH', '/7', '{"costo":"0.01"}', 200];
        yield ['eliminar', 'DELETE', '/7', '', 204];
        yield ['toggleEstado', 'PATCH', '/7/estado', '', 200];
    }

    public function test_no_envia_http_sin_identidad_autenticada(): void
    {
        $this->capturar(AuthenticationException::class, fn () => $this->cliente()->crear($this->peticion(), []));
        Http::assertNothingSent();
    }

    #[DataProvider('idsInvalidos')]
    public function test_rechaza_id_invalido_sin_enviar_peticion(mixed $id): void
    {
        $this->capturar(ValidationException::class, fn () => $this->cliente()->obtener($this->peticion($this->operador()), $id));
        Http::assertNothingSent();
    }

    public static function idsInvalidos(): iterable
    {
        foreach ([null, true, 1.0, '0', '01', '1e2', '-1', '9223372036854775808', '../7'] as $id) {
            yield [$id];
        }
    }

    #[DataProvider('cuerposInvalidos')]
    public function test_rechaza_tipos_y_campos_de_transporte_sin_enviar_http(array $datos): void
    {
        $this->capturar(ValidationException::class, fn () => $this->cliente()->crear($this->peticion($this->operador()), $datos));
        Http::assertNothingSent();
    }

    public static function cuerposInvalidos(): iterable
    {
        yield [['costo' => 12.30]];
        yield [['categorias' => [1, ['latitud' => INF]]]];
        yield [['desconocido' => (object) []]];
        yield [['_token' => 'csrf-ficticio']];
        yield [['_method' => 'PATCH']];
        yield [['imagen_portada' => null]];
        yield [['quitar_portada' => false]];
        yield [['nombre' => "\xB1"]];
    }

    public function test_limite_de_bytes_rechaza_cuerpo_excesivo_sin_enviar_http(): void
    {
        $exception = $this->capturar(HttpException::class, fn () => $this->cliente()->crear($this->peticion($this->operador()), ['nombre' => str_repeat('x', 65536)]));
        self::assertSame(413, $exception->getStatusCode());
        Http::assertNothingSent();
    }

    public function test_acepta_cuerpo_de_exactamente_65536_bytes(): void
    {
        Http::fake(['https://catalogo.test/api/operador/actividades' => Http::response(['data' => ['id' => '7']], 201)]);
        // {"nombre":""} ocupa trece bytes ASCII.
        $this->cliente()->crear($this->peticion($this->operador()), ['nombre' => str_repeat('x', 65523)]);
        Http::assertSent(static fn (PeticionSaliente $request): bool => strlen($request->body()) === 65536);
        Http::assertSentCount(1);
    }

    #[DataProvider('filtrosInvalidos')]
    public function test_filtros_incompatibles_no_generan_peticion(array $filtros): void
    {
        $this->capturar(ValidationException::class, fn () => $this->cliente()->listarDelOperador($this->peticion($this->operador()), $filtros));
        Http::assertNothingSent();
    }

    public static function filtrosInvalidos(): iterable
    {
        yield [['operador_id' => '999']];
        yield [['buscar' => ['otra']]];
        yield [['page' => true]];
        yield [['destino_id' => 1.5]];
    }

    #[DataProvider('tiemposInvalidos')]
    public function test_configuracion_de_tiempos_invalida_no_envia_http(mixed $timeout, mixed $conexion): void
    {
        config()->set(['catalogo.timeout' => $timeout, 'catalogo.connect_timeout' => $conexion]);
        $this->capturar(LogicException::class, fn () => $this->cliente()->obtener($this->peticion($this->operador()), '7'));
        Http::assertNothingSent();
    }

    public static function tiemposInvalidos(): iterable
    {
        yield [0, 1];
        yield [31, 1];
        yield ['10', 3];
        yield [10, 0];
        yield [10, 11];
    }

    public function test_http_local_no_se_permite_en_produccion(): void
    {
        $this->app->instance('env', 'production');
        config()->set('catalogo.url', 'http://127.0.0.1:8001');
        $this->capturar(LogicException::class, fn () => $this->cliente()->obtener($this->peticion($this->operador()), '7'));
        Http::assertNothingSent();
    }

    #[DataProvider('origenesInvalidos')]
    public function test_no_envia_jwt_a_un_origen_invalido(mixed $origen): void
    {
        config()->set('catalogo.url', $origen);
        $this->capturar(LogicException::class, fn () => $this->cliente()->obtener($this->peticion($this->operador()), '7'));
        Http::assertNothingSent();
    }

    public static function origenesInvalidos(): iterable
    {
        yield [null];
        yield ['https://catalogo.test/api'];
        yield ['https://usuario:clave@catalogo.test'];
        yield ['https://catalogo.test?otro=1'];
        yield ['https://catalogo.test#fragmento'];
        yield ['http://servidor-remoto.test'];
        yield ['file:///tmp/catalogo'];
    }

    #[DataProvider('erroresRemotos')]
    public function test_traduce_error_remoto_sin_exponer_cuerpo_y_sin_reintentos(int $remoto, int $local): void
    {
        Http::fake(['https://catalogo.test/api/operador/actividades/7' => Http::response('DETALLE_PRIVADO', $remoto)]);
        $exception = $this->capturar(HttpException::class, fn () => $this->cliente()->obtener($this->peticion($this->operador()), '7'));
        self::assertSame($local, $exception->getStatusCode());
        self::assertStringNotContainsString('DETALLE_PRIVADO', $exception->getMessage());
        self::assertNull($exception->getPrevious());
        // Una consulta que recibe 503 se reintenta (3 intentos); el resto de errores no.
        Http::assertSentCount($remoto === 503 ? 3 : 1);
    }

    public static function erroresRemotos(): iterable
    {
        foreach ([400 => 400, 401 => 502, 404 => 404, 409 => 409, 413 => 413, 415 => 415, 503 => 503, 500 => 502, 302 => 502] as $remoto => $local) {
            yield [$remoto, $local];
        }
    }

    public function test_error_de_propiedad_devuelve_excepcion_de_autorizacion(): void
    {
        Http::fake(['https://catalogo.test/api/operador/actividades/7' => Http::response('DETALLE_PRIVADO', 403)]);
        $exception = $this->capturar(AuthorizationException::class, fn () => $this->cliente()->obtener($this->peticion($this->operador()), '7'));
        self::assertStringNotContainsString('DETALLE_PRIVADO', $exception->getMessage());
        Http::assertSentCount(1);
    }

    public function test_errores_422_solo_conservan_campos_permitidos_con_mensajes_genericos(): void
    {
        Http::fake(['https://catalogo.test/api/operador/actividades' => Http::response(['error' => ['campos' => [
            'costo' => ['DETALLE_PRIVADO'], 'categorias.0' => ['DETALLE_PRIVADO'], 'password' => ['DETALLE_PRIVADO'],
        ]]], 422)]);
        $exception = $this->capturar(ValidationException::class, fn () => $this->cliente()->crear($this->peticion($this->operador()), []));
        self::assertSame(['costo', 'categorias.0'], array_keys($exception->errors()));
        self::assertStringNotContainsString('DETALLE_PRIVADO', json_encode($exception->errors()));
        Http::assertSentCount(1);
    }

    #[DataProvider('respuestasInvalidas')]
    public function test_rechaza_respuestas_exitosas_incompatibles(string $cuerpo, string $tipo, int $estado): void
    {
        Http::fake(['https://catalogo.test/api/operador/actividades/7' => Http::response($cuerpo, $estado, ['Content-Type' => $tipo])]);
        $exception = $this->capturar(HttpException::class, fn () => $this->cliente()->obtener($this->peticion($this->operador()), '7'));
        self::assertSame(502, $exception->getStatusCode());
        Http::assertSentCount(1);
    }

    public static function respuestasInvalidas(): iterable
    {
        yield ['{', 'application/json', 200];
        yield ['[]', 'application/json', 200];
        yield ['{"data":null}', 'application/json', 200];
        yield ['{"data":{}}', 'text/plain', 200];
        yield ['{"data":{}}', 'application/json', 201];
    }

    public function test_fallo_de_conexion_no_se_reintenta_ni_expone_excepcion_original(): void
    {
        $intentos = 0;
        Http::fake(['https://catalogo.test/api/operador/actividades' => static function () use (&$intentos) {
            $intentos++;

            return Http::failedConnection('DETALLE_PRIVADO');
        }]);
        $exception = $this->capturar(HttpException::class, fn () => $this->cliente()->crear($this->peticion($this->operador()), []));
        self::assertSame(503, $exception->getStatusCode());
        self::assertSame(1, $intentos);
        self::assertNull($exception->getPrevious());
        self::assertStringNotContainsString('DETALLE_PRIVADO', $exception->getMessage());
    }

    private function cliente(): ClienteCatalogoActividades
    {
        return new ClienteCatalogoActividades(new FirmadorIdentidadCatalogo);
    }
}
