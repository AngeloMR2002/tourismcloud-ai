<?php

namespace Tests\Unit;

use App\Modules\Actividades\Services\FirmadorIdentidadCatalogo;
use App\Modules\Usuarios\Models\Organizacion;
use Firebase\JWT\JWT;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

final class FirmadorIdentidadCatalogoTest extends CatalogoAisladoTestCase
{
    public function test_firma_identidad_de_sesion_y_peticion_exacta_con_hs256(): void
    {
        $request = $this->peticion($this->operador());
        $antes = time();
        $token = (new FirmadorIdentidadCatalogo)->firmar($request, 'POST', '/api/operador/actividades', 'application/json', '{"costo":"12.30"}');
        $datos = $this->decodificar($token);
        $despues = time();

        self::assertSame('42', $datos->sub);
        self::assertSame('operador_turistico', $datos->rol);
        self::assertSame('activo', $datos->estado);
        self::assertNull($datos->org);
        self::assertSame(1, $datos->ver);
        self::assertSame('tourismcloud-monolito', $datos->iss);
        self::assertSame('tourismcloud-catalogo', $datos->aud);
        self::assertSame('POST', $datos->method);
        self::assertSame('/api/operador/actividades', $datos->target);
        self::assertSame('application/json', $datos->content_type);
        self::assertSame(hash('sha256', '{"costo":"12.30"}'), $datos->body_sha256);
        self::assertSame(30, $datos->exp - $datos->iat);
        self::assertGreaterThanOrEqual($antes, $datos->iat);
        self::assertLessThanOrEqual($despues, $datos->iat);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $datos->jti);
        self::assertCount(14, get_object_vars($datos));
        [$cabecera] = explode('.', $token);
        self::assertSame(['typ' => 'tourismcloud-admin+jwt', 'alg' => 'HS256', 'kid' => 'catalogo-v1'],
            json_decode(JWT::urlsafeB64Decode($cabecera), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_firma_la_empresa_del_usuario_como_cadena(): void
    {
        $operador = $this->operador(['organizacion_id' => 7]);
        $operador->setRelation('organizacion', new Organizacion(['estado' => 'activo']));
        $datos = $this->decodificar((new FirmadorIdentidadCatalogo)->firmar($this->peticion($operador), 'GET', '/api/operador/actividades', '', ''));

        self::assertSame('7', $datos->org);
    }

    public function test_no_firma_para_el_personal_de_una_empresa_desactivada(): void
    {
        $operador = $this->operador(['organizacion_id' => 7]);
        $operador->setRelation('organizacion', new Organizacion(['estado' => 'inactivo']));

        $this->expectException(AuthorizationException::class);

        (new FirmadorIdentidadCatalogo)->firmar($this->peticion($operador), 'GET', '/api/operador/actividades', '', '');
    }

    public function test_cada_afirmacion_tiene_un_jti_nuevo(): void
    {
        $firmador = new FirmadorIdentidadCatalogo;
        $request = $this->peticion($this->operador());
        $primera = $this->decodificar($firmador->firmar($request, 'GET', '/api/operador/actividades', '', ''));
        $segunda = $this->decodificar($firmador->firmar($request, 'GET', '/api/operador/actividades', '', ''));

        self::assertNotSame($primera->jti, $segunda->jti);
    }

    public function test_no_acepta_identidad_en_parametros_sin_usuario_autenticado(): void
    {
        $this->capturar(AuthenticationException::class, fn () => (new FirmadorIdentidadCatalogo)
            ->firmar($this->peticion(), 'GET', '/api/operador/actividades', '', ''));
    }

    public function test_no_acepta_usuario_no_persistido(): void
    {
        $usuario = $this->operador();
        $usuario->exists = false;
        $this->capturar(AuthenticationException::class, fn () => (new FirmadorIdentidadCatalogo)
            ->firmar($this->peticion($usuario), 'GET', '/api/operador/actividades', '', ''));
    }

    #[DataProvider('rolesYEstados')]
    public function test_denega_roles_o_estados_no_autorizados(string $rol, string $estado): void
    {
        $this->capturar(AuthorizationException::class, fn () => (new FirmadorIdentidadCatalogo)
            ->firmar($this->peticion($this->operador(['rol' => $rol, 'estado' => $estado])), 'GET', '/api/operador/actividades', '', ''));
    }

    public static function rolesYEstados(): iterable
    {
        yield ['administrador', 'activo'];
        yield ['proveedor', 'activo'];
        yield ['turista', 'activo'];
        yield ['operador_turistico', 'inactivo'];
    }

    #[DataProvider('configuracionesInvalidas')]
    public function test_rechaza_configuracion_incompatible(string $campo, mixed $valor): void
    {
        config()->set('catalogo.identidad.'.$campo, $valor);
        $exception = $this->capturar(LogicException::class, fn () => (new FirmadorIdentidadCatalogo)
            ->firmar($this->peticion($this->operador()), 'GET', '/api/operador/actividades', '', ''));
        self::assertNull($exception->getPrevious());
    }

    public static function configuracionesInvalidas(): iterable
    {
        yield ['version', '1'];
        yield ['emisor', 'otro'];
        yield ['audiencia', 'otro'];
        yield ['algoritmo', 'HS384'];
        yield ['tipo', 'JWT'];
        yield ['identificador_clave', 'otra'];
        yield ['vigencia', 31];
        yield ['vigencia', 0];
        yield ['vigencia', '30'];
        yield ['secreto', null];
        yield ['secreto', 'corto'];
        yield ['secreto', '                                '];
    }

    public function test_rechaza_app_key_como_secreto_incluso_si_tiene_longitud_suficiente(): void
    {
        config()->set('app.key', $this->secreto);
        $this->capturar(LogicException::class, fn () => (new FirmadorIdentidadCatalogo)
            ->firmar($this->peticion($this->operador()), 'GET', '/api/operador/actividades', '', ''));
    }

    #[DataProvider('peticionesInvalidas')]
    public function test_rechaza_destinos_metodos_y_contenidos_fuera_del_contrato(string $metodo, string $destino, string $tipo): void
    {
        $this->capturar(InvalidArgumentException::class, fn () => (new FirmadorIdentidadCatalogo)
            ->firmar($this->peticion($this->operador()), $metodo, $destino, $tipo, ''));
    }

    public static function peticionesInvalidas(): iterable
    {
        yield ['PUT', '/api/operador/actividades/7', 'application/json'];
        yield ['GET', '//otro/actividades', ''];
        yield ['GET', '/api/catalogo/actividades', ''];
        yield ['GET', '/api/operador/actividades/01', ''];
        yield ['GET', '/api/operador/actividades#fragmento', ''];
        yield ['GET', '/api/operador/actividades?buscar=sin codificar', ''];
        yield ['POST', '/api/operador/actividades', 'multipart/form-data'];
    }

    public function test_preserva_identificador_bigint_maximo(): void
    {
        $usuario = $this->operador(['id' => '9223372036854775807']);
        $token = (new FirmadorIdentidadCatalogo)->firmar($this->peticion($usuario), 'GET', '/api/operador/actividades', '', '');
        self::assertSame('9223372036854775807', $this->decodificar($token)->sub);
    }
}
