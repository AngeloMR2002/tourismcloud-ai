<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Tests\TestCase;

/** HTTP y vistas reales; catálogo simulado y SQL limitado a consultas de Usuarios. */
#[AllowMockObjectsWithoutExpectations]
class DestinosCatalogoTest extends TestCase
{
    private string $secreto;

    private array $consultas = [];

    public function createApplication()
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->beforeBootstrapping(LoadEnvironmentVariables::class, static function ($app): void {
            $app->useEnvironmentPath(__DIR__.'/__sin_archivos_de_entorno__');
        });
        $app->afterResolving('db', static function ($db): void {
            foreach (['pgsql', 'sqlite', 'mysql', 'mariadb', 'sqlsrv'] as $driver) {
                $db->extend($driver, static fn () => throw new LogicException('Conexión real prohibida en esta suite.'));
            }
        });
        $app->instance('log', new NullLogger);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->usarPortalDePrueba();
        $this->withoutVite();
        $this->secreto = bin2hex(random_bytes(48));
        config()->set([
            'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)),
            'app.debug' => false,
            'catalogo.url' => 'https://catalogo.test',
            'catalogo.identidad.secreto' => $this->secreto,
            'database.default' => 'pgsql',
            'database.connections.pgsql' => ['driver' => 'pgsql', 'database' => 'solo_simulacion'],
            'session.driver' => 'array',
        ]);
        $conexion = $this->getMockBuilder(PostgresConnection::class)
            ->setConstructorArgs([static fn () => throw new LogicException('PDO prohibido en esta suite.')])
            ->onlyMethods(['select'])->getMock();
        $conexion->method('select')->willReturnCallback(function ($sql, $bindings = []): array {
            self::assertStringContainsString('from "usuarios"', $sql, 'Destinos no debe consultar tablas locales del catálogo.');
            $this->consultas[] = [$sql, $bindings];
            if (str_contains($sql, 'count(*)')) {
                // 42 es un operador activo; 43, uno desactivado: solo existe si la consulta no filtra por estado.
                $existe = in_array(42, $bindings) || (in_array(43, $bindings) && ! in_array('activo', $bindings, true));

                return [(object) ['aggregate' => $existe ? 1 : 0]];
            }

            return [(object) ['id' => 42, 'nombre' => 'Ana', 'apellido' => 'Operadora', 'rol' => 'operador_turistico', 'estado' => 'activo']];
        });
        $this->app->make('db')->extend('pgsql', static fn () => $conexion);
        Http::preventStrayRequests();
    }

    public function test_listado_remoto_resuelve_operadores_y_enlaces_en_el_monolito(): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos?page=2' => Http::response([
            'data' => [$this->destino(), $this->destino(['id' => 902, 'nombre' => 'Segundo destino'])],
            'meta' => ['total' => 22, 'per_page' => 10, 'current_page' => 2],
            'links' => ['next' => 'https://catalogo.test/api/admin/destinos?page=3'],
        ])]);

        $respuesta = $this->actingAs($this->usuario())->get('/admin/destinos?page=2');

        $respuesta->assertOk()->assertSee('Destino remoto')->assertSee('Ana Operadora')
            ->assertSee('/admin/destinos/901/edit')->assertSee('name="estado" value="inactivo"', false)
            ->assertSee('/admin/destinos?page=3', false)->assertDontSee('https://catalogo.test');
        self::assertCount(1, $this->consultas);
        Http::assertSentCount(1);
        $this->comprobarFirma('GET', '/api/admin/destinos?page=2', '');
    }

    public function test_creacion_conserva_google_places_y_operadores_activos(): void
    {
        Http::fake();

        $this->actingAs($this->usuario())->get('/admin/destinos/create')->assertOk()
            ->assertSee('Ana')->assertSee('AutocompleteSuggestion', false)->assertSee('name="operador_id"', false);

        Http::assertNothingSent();
        self::assertSame(['operador_turistico', 'activo'], $this->consultas[0][1]);
    }

    public function test_edicion_funciona_con_id_que_no_existe_localmente(): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos/901' => Http::response(['data' => $this->destino()])]);

        $this->actingAs($this->usuario())->get('/admin/destinos/901/edit')->assertOk()
            ->assertSee('Destino remoto')->assertSee('/admin/destinos/901')->assertSee('Ana Operadora');

        Http::assertSentCount(1);
        $this->comprobarFirma('GET', '/api/admin/destinos/901', '');
    }

    public function test_crea_en_catalogo_y_excluye_campos_de_transporte_e_identidad(): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos' => Http::response(['data' => $this->destino()], 201)]);
        $datos = ['nombre' => 'Cusco', 'pais' => 'Perú', 'estado' => 'activo', 'operador_id' => '42'];

        $this->actingAs($this->usuario())->post('/admin/destinos', $datos + ['_token' => 'secreto', 'rol' => 'turista', 'organizacion_id' => 99])
            ->assertRedirect(route('admin.destinos.index'))->assertSessionHas('exito', __('admin_destinations.created'));

        Http::assertSentCount(1);
        $this->comprobarFirma('POST', '/api/admin/destinos', json_encode($datos, JSON_THROW_ON_ERROR));
    }

    public function test_sube_la_portada_como_carga_firmada_y_la_asocia_al_crear(): void
    {
        $carga = '9b2f7c1e-4d3a-4f6b-8c2d-1a2b3c4d5e6f';
        Http::fake([
            'https://catalogo.test/api/admin/destinos/cargas/portada' => Http::response(['data' => ['id' => $carga, 'tipo' => 'portada']], 201),
            'https://catalogo.test/api/admin/destinos' => Http::response(['data' => $this->destino()], 201),
        ]);
        $imagen = UploadedFile::fake()->image('chimbote.png');
        $datos = ['nombre' => 'Chimbote', 'pais' => 'Perú', 'estado' => 'activo'];

        $this->actingAs($this->usuario())->post('/admin/destinos', $datos + ['imagen_portada' => $imagen, 'quitar_portada' => '1'])
            ->assertRedirect(route('admin.destinos.index'))->assertSessionHas('exito', __('admin_destinations.created'));

        Http::assertSentCount(2);
        Http::assertSent(function ($peticion) use ($imagen): bool {
            if (! str_ends_with($peticion->url(), '/cargas/portada')) {
                return false;
            }
            $firma = JWT::decode(substr($peticion->header('Authorization')[0], 7), new Key($this->secreto, 'HS256'));
            self::assertSame('image/png', $firma->content_type);
            self::assertSame(hash('sha256', (string) file_get_contents($imagen->getPathname())), $firma->body_sha256);

            return true;
        });
        // Al crear no hay portada que quitar: solo viaja el identificador de la carga.
        $cuerpo = json_encode($datos + ['portada_carga' => $carga], JSON_THROW_ON_ERROR);
        Http::assertSent(fn ($peticion): bool => $peticion->url() === 'https://catalogo.test/api/admin/destinos'
            && $peticion->body() === $cuerpo && $peticion->hasHeader('Content-Type', 'application/json'));
    }

    public function test_quitar_la_portada_al_editar_y_rechazar_archivos_que_no_son_imagen(): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos/901' => Http::response(['data' => $this->destino()])]);
        $datos = ['nombre' => 'Cusco', 'pais' => 'Perú', 'estado' => 'activo', 'operador_id' => null];

        $this->actingAs($this->usuario())->put('/admin/destinos/901', $datos + ['quitar_portada' => '1'])
            ->assertRedirect(route('admin.destinos.index'));
        $this->comprobarFirma('PATCH', '/api/admin/destinos/901', json_encode($datos + ['quitar_portada' => true], JSON_THROW_ON_ERROR));

        $this->put('/admin/destinos/901', $datos + ['imagen_portada' => UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors(['imagen_portada' => __('admin_destinations.cover_valid_image')]);
        Http::assertSentCount(1);
    }

    public function test_una_portada_descartada_por_php_muestra_un_mensaje_y_no_la_clave_de_traduccion(): void
    {
        Http::fake();
        $ruta = tempnam(sys_get_temp_dir(), 'portada');
        file_put_contents($ruta, 'contenido');
        // Así llega una imagen mayor que upload_max_filesize: PHP la descarta y Laravel aplica la regla «uploaded».
        $imagen = new UploadedFile($ruta, 'chimbote.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);
        $datos = ['nombre' => 'Cusco', 'pais' => 'Perú', 'estado' => 'activo', 'operador_id' => null];

        $this->actingAs($this->usuario())->put('/admin/destinos/901', $datos + ['imagen_portada' => $imagen])
            ->assertSessionHasErrors(['imagen_portada' => 'No se pudo subir el archivo imagen de portada. Comprueba que no supere el tamaño máximo permitido.']);
        Http::assertNothingSent();
        @unlink($ruta);
    }

    public function test_la_edicion_muestra_la_portada_actual_y_permite_quitarla(): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos/901' => Http::response(['data' => $this->destino([
            'imagen_portada' => 'destinos/portadas/cusco.png', 'portada_url' => 'https://catalogo.test/storage/destinos/portadas/cusco.png',
        ])])]);

        $this->actingAs($this->usuario())->get('/admin/destinos/901/edit')->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('src="https://catalogo.test/storage/destinos/portadas/cusco.png"', false)
            ->assertSee(__('admin_destinations.remove_cover'));
    }

    public function test_actualiza_en_catalogo_y_permite_desasignar_operador(): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos/901' => Http::response(['data' => $this->destino(['operador_id' => null])])]);
        $datos = ['nombre' => 'Cusco editado', 'pais' => 'Perú', 'estado' => 'activo', 'operador_id' => null];

        $this->actingAs($this->usuario())->put('/admin/destinos/901', $datos)
            ->assertRedirect(route('admin.destinos.index'))->assertSessionHas('exito', __('admin_destinations.updated'));

        Http::assertSentCount(1);
        $this->comprobarFirma('PATCH', '/api/admin/destinos/901', json_encode($datos, JSON_THROW_ON_ERROR));
        self::assertSame([], $this->consultas);
    }

    public function test_cambia_estado_sin_consultar_destino_local_ni_invertirlo_remotamente(): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos/901/estado' => Http::response(['data' => $this->destino(['estado' => 'inactivo'])])]);

        $this->actingAs($this->usuario())->from('/admin/destinos')->patch('/admin/destinos/901/toggle-estado', ['estado' => 'inactivo'])
            ->assertRedirect('/admin/destinos')->assertSessionHas('exito', __('admin_destinations.status_updated'));

        Http::assertSentCount(1);
        $this->comprobarFirma('PATCH', '/api/admin/destinos/901/estado', '{"estado":"inactivo"}');
        self::assertSame([], $this->consultas);
    }

    public function test_rechaza_un_operador_desactivado_antes_de_enviar_http(): void
    {
        Http::fake();

        $this->actingAs($this->usuario())->from('/admin/destinos/create')->post('/admin/destinos', [
            'nombre' => 'Cusco', 'pais' => 'Perú', 'estado' => 'activo', 'operador_id' => 43,
        ])->assertRedirect('/admin/destinos/create')
            ->assertSessionHasErrors(['operador_id' => __('admin_destinations.operator_unavailable')]);

        Http::assertNothingSent();
    }

    public function test_rechaza_operador_inexistente_antes_de_enviar_http(): void
    {
        Http::fake();

        $this->actingAs($this->usuario())->from('/admin/destinos/create')->post('/admin/destinos', [
            'nombre' => 'Cusco', 'pais' => 'Perú', 'estado' => 'activo', 'operador_id' => 999,
        ])->assertRedirect('/admin/destinos/create')->assertSessionHasErrors('operador_id');

        Http::assertNothingSent();
    }

    public function test_validaciones_locales_impiden_enviar_datos_incorrectos(): void
    {
        Http::fake();

        $this->actingAs($this->usuario())->post('/admin/destinos', ['latitud' => 91])
            ->assertSessionHasErrors(['nombre', 'pais', 'estado', 'latitud']);
        $this->patch('/admin/destinos/901/toggle-estado', [])->assertSessionHasErrors('estado');

        Http::assertNothingSent();
    }

    public function test_errores_422_remotos_se_muestran_por_campo_y_conservan_entrada(): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos' => Http::response([
            'message' => 'Error interno privado', 'errors' => ['nombre' => ['Mensaje remoto privado']],
        ], 422)]);

        $this->actingAs($this->usuario())->from('/admin/destinos/create')->post('/admin/destinos', [
            'nombre' => 'Cusco', 'pais' => 'Perú', 'estado' => 'activo',
        ])->assertRedirect('/admin/destinos/create')->assertSessionHasErrors(['nombre' => __('admin_destinations.invalid_field')])
            ->assertSessionHasInput('nombre', 'Cusco');

        $this->withCookie(config('session.cookie'), $this->app['session.store']->getId())
            ->get('/admin/destinos/create')->assertOk()->assertSee(__('admin_destinations.invalid_field'))->assertDontSee('Mensaje remoto privado');
        Http::assertSentCount(1);
    }

    public function test_timeout_de_escritura_conserva_entrada_y_no_reintenta(): void
    {
        $intentos = 0;
        Http::fake(['https://catalogo.test/api/admin/destinos' => static function () use (&$intentos): never {
            $intentos++;
            throw new ConnectionException('Fallo privado de conexión');
        }]);

        $this->actingAs($this->usuario())->from('/admin/destinos/create')->post('/admin/destinos', [
            'nombre' => 'Cusco', 'pais' => 'Perú', 'estado' => 'activo',
        ])->assertRedirect('/admin/destinos/create')->assertSessionHasErrors(['catalogo' => __('admin_destinations.catalog_unavailable')])
            ->assertSessionHasInput('nombre', 'Cusco');

        self::assertSame(1, $intentos);
        $this->withCookie(config('session.cookie'), $this->app['session.store']->getId())
            ->get('/admin/destinos/create')->assertOk()->assertSee(__('admin_destinations.catalog_unavailable'));
    }

    #[DataProvider('respuestasFallidas')]
    public function test_fallo_de_consulta_no_usa_datos_locales(int $remoto, int $esperado): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos/901' => Http::response(['message' => 'Fallo privado'], $remoto)]);

        $this->actingAs($this->usuario())->get('/admin/destinos/901/edit')->assertStatus($esperado)->assertDontSee('Fallo privado');

        self::assertSame([], $this->consultas);
        // Una consulta que recibe 503 se reintenta (3 intentos); el resto de errores no.
        Http::assertSentCount($remoto === 503 ? 3 : 1);
    }

    public static function respuestasFallidas(): iterable
    {
        yield 'inexistente' => [404, 404];
        yield 'firma rechazada' => [401, 502];
        yield 'prohibido' => [403, 403];
        yield 'servicio caido' => [503, 503];
        yield 'error remoto' => [500, 502];
        yield 'redireccion' => [302, 502];
    }

    public function test_respuesta_malformada_se_rechaza_con_502(): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos/901' => Http::response(['data' => ['nombre' => 'Sin identificador']])]);

        $this->actingAs($this->usuario())->get('/admin/destinos/901/edit')->assertStatus(502);

        Http::assertSentCount(1);
    }

    public function test_escritura_con_respuesta_invalida_no_anuncia_exito(): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos' => Http::response(['data' => []], 201)]);

        $this->actingAs($this->usuario())->from('/admin/destinos/create')->post('/admin/destinos', [
            'nombre' => 'Cusco', 'pais' => 'Perú', 'estado' => 'activo',
        ])->assertRedirect('/admin/destinos/create')->assertSessionHasErrors('catalogo')->assertSessionMissing('exito');

        Http::assertSentCount(1);
    }

    #[DataProvider('respuestasInvalidas')]
    public function test_respuesta_fuera_del_contrato_devuelve_502(mixed $cuerpo, array $cabeceras): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos?page=1' => Http::response($cuerpo, 200, $cabeceras)]);

        $this->actingAs($this->usuario())->get('/admin/destinos')->assertStatus(502);

        Http::assertSentCount(1);
        self::assertSame([], $this->consultas);
    }

    public static function respuestasInvalidas(): iterable
    {
        yield 'html' => ['<html>Error privado</html>', ['Content-Type' => 'text/html']];
        yield 'json invalido' => ['{', ['Content-Type' => 'application/json']];
        yield 'sin datos' => [['message' => 'Sin datos'], []];
        yield 'sin paginacion' => [['data' => []], []];
        yield 'meta invalida' => [['data' => [], 'meta' => ['total' => -1, 'per_page' => 0, 'current_page' => 1]], []];
    }

    public function test_html_remoto_se_escapa_al_mostrar_el_destino(): void
    {
        Http::fake(['https://catalogo.test/api/admin/destinos/901' => Http::response([
            'data' => $this->destino(['nombre' => '<script>alert(1)</script>']),
        ])]);

        $this->actingAs($this->usuario())->get('/admin/destinos/901/edit')->assertOk()
            ->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false);

        Http::assertSentCount(1);
    }

    public function test_pagina_invalida_no_envia_peticion(): void
    {
        Http::fake();

        $this->actingAs($this->usuario())->get('/admin/destinos?page=0')->assertSessionHasErrors('page');

        Http::assertNothingSent();
    }

    #[DataProvider('usuariosSinPermiso')]
    public function test_usuario_sin_permiso_no_contacta_catalogo(?string $rol, string $estado, int $codigo): void
    {
        Http::fake();
        if ($rol !== null) {
            $this->actingAs($this->usuario(['rol' => $rol, 'estado' => $estado]));
        }
        foreach ([['GET', '/admin/destinos'], ['GET', '/admin/destinos/create'], ['GET', '/admin/destinos/901/edit'], ['POST', '/admin/destinos'], ['PUT', '/admin/destinos/901'], ['PATCH', '/admin/destinos/901/toggle-estado']] as [$metodo, $ruta]) {
            $this->call($metodo, $ruta)->assertStatus($codigo);
        }

        Http::assertNothingSent();
    }

    public static function usuariosSinPermiso(): iterable
    {
        yield 'invitado' => [null, 'activo', 302];
        yield 'turista' => ['turista', 'activo', 403];
        yield 'operador' => ['operador_turistico', 'activo', 403];
        yield 'proveedor' => ['proveedor', 'activo', 403];
        yield 'administrador inactivo' => ['administrador', 'inactivo', 302];
    }

    private function usuario(array $datos = []): Usuario
    {
        $usuario = new Usuario;
        $usuario->setRawAttributes(array_replace([
            'id' => 7, 'nombre' => 'Admin', 'apellido' => 'Prueba', 'rol' => 'administrador', 'estado' => 'activo',
        ], $datos));
        $usuario->exists = true;

        return $usuario;
    }

    private function destino(array $datos = []): array
    {
        return array_replace([
            'id' => 901, 'nombre' => 'Destino remoto', 'pais' => 'Perú', 'estado' => 'activo',
            'operador_id' => 42, 'descripcion' => null, 'region' => null, 'ciudad' => null,
            'latitud' => '-13.5', 'longitud' => '-71.9',
        ], $datos);
    }

    private function comprobarFirma(string $metodo, string $ruta, string $cuerpo): void
    {
        Http::assertSent(function ($peticion) use ($metodo, $ruta, $cuerpo): bool {
            self::assertSame($metodo, $peticion->method());
            self::assertSame('https://catalogo.test'.$ruta, $peticion->url());
            self::assertSame($cuerpo, $peticion->body());
            $datos = JWT::decode(substr($peticion->header('Authorization')[0], 7), new Key($this->secreto, 'HS256'));
            self::assertSame('7', $datos->sub);
            self::assertSame('administrador', $datos->rol);
            self::assertSame($metodo, $datos->method);
            self::assertSame($ruta, $datos->target);
            self::assertSame('application/json', $datos->content_type);
            self::assertSame(hash('sha256', $cuerpo), $datos->body_sha256);
            self::assertFalse($peticion->hasHeader('Cookie'));

            return true;
        });
    }
}
