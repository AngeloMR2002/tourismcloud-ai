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
class EstablecimientosCatalogoTest extends TestCase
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
            self::assertDoesNotMatchRegularExpression('/from "(?:establecimientos|destinos|categorias_interes|imagenes|horarios)"/', $sql);
            $this->consultas[] = [$sql, $bindings];

            return [];
        });
        $this->app->make('db')->extend('pgsql', static fn () => $conexion);
        Http::preventStrayRequests();
    }

    private function usuario(string $rol = 'proveedor'): Usuario
    {
        $usuario = new Usuario;
        $usuario->setRawAttributes(['id' => 42, 'nombre' => 'Ana', 'apellido' => 'Operadora', 'rol' => $rol, 'estado' => 'activo']);
        $usuario->exists = true;

        return $usuario;
    }

    private function establecimiento(): array
    {
        return ['id' => '901', 'destino_id' => '91', 'nombre' => 'Museo remoto', 'descripcion' => 'Historia remota',
            'tipo' => 'hotel', 'direccion' => 'Calle remota 123', 'rango_precio' => 'Medio', 'latitud' => '-13.5', 'longitud' => '-71.9',
            'estado' => 'activo', 'imagen_portada' => 'establecimientos/portadas/museo.png', 'portada_url' => 'https://catalogo.test/storage/establecimientos/portadas/museo.png',
            'destino' => ['id' => '91', 'nombre' => 'Destino remoto', 'estado' => 'inactivo'],
            'categorias' => [['id' => '33', 'nombre' => 'Cultura remota']], 'horarios' => ['lunes' => ['abre' => '09:00', 'cierra' => '18:00']],
            'imagenes' => [['id' => '51', 'url' => 'https://catalogo.test/storage/establecimientos/galeria/foto.png', 'orden' => 0, 'alt_text' => 'Museo']]];
    }

    private function opciones(): array
    {
        return ['destinos' => [['id' => '91', 'nombre' => 'Destino remoto', 'estado' => 'inactivo']], 'categorias' => [['id' => '33', 'nombre' => 'Cultura remota']]];
    }

    private function datos(): array
    {
        return ['destino_id' => '91', 'nombre' => 'Museo remoto', 'descripcion' => 'Historia remota', 'tipo' => 'hotel', 'direccion' => 'Calle remota 123', 'rango_precio' => 'Medio', 'latitud' => '-13.5', 'longitud' => '-71.9', 'estado' => 'activo', 'categorias' => ['33']];
    }

    public function test_listado_proveedor_y_formularios_usan_api_sin_catalogo_local(): void
    {
        Http::fake([
            'https://catalogo.test/api/proveedor/establecimientos' => Http::response(['data' => [$this->establecimiento()], 'meta' => ['total' => 1, 'per_page' => 20, 'current_page' => 1]]),
            'https://catalogo.test/api/proveedor/establecimientos/opciones' => Http::response(['data' => $this->opciones()]),
            'https://catalogo.test/api/proveedor/establecimientos/901' => Http::response(['data' => $this->establecimiento()]),
        ]);
        $this->actingAs($this->usuario())->get('/proveedor/establecimientos')->assertOk()->assertSee('Museo remoto')->assertSee('https://catalogo.test/storage/establecimientos/portadas/museo.png', false)->assertSee('name="estado" value="inactivo"', false);
        $this->get('/proveedor/establecimientos/create')->assertOk()->assertSee('Cultura remota')->assertSee('google.maps', false);
        $this->get('/proveedor/establecimientos/901/edit')->assertOk()->assertSee('Museo remoto')->assertSee('https://catalogo.test/storage/establecimientos/galeria/foto.png', false);
        Http::assertSentCount(5);
        self::assertSame([], $this->consultas);
        $this->comprobarFirmas();
    }

    public function test_el_listado_muestra_niveles_de_precio_en_ambos_idiomas(): void
    {
        $hotel = array_replace($this->establecimiento(), ['rango_precio' => 'Lujoso']);
        $restaurante = array_replace($this->establecimiento(), ['id' => '902', 'rango_precio' => 'Bajo', 'tipo' => 'restaurante']);
        Http::fake([
            'https://catalogo.test/api/proveedor/establecimientos' => ['data' => [$hotel, $restaurante], 'meta' => ['total' => 2, 'per_page' => 20, 'current_page' => 1]],
            'https://catalogo.test/api/proveedor/establecimientos/opciones' => ['data' => $this->opciones()],
        ]);
        $this->actingAs($this->usuario());

        $this->withSession(['interface_locale' => 'es'])->get(route('proveedor.establecimientos.index'))
            ->assertOk()->assertSee('Lujoso $$$$')->assertSee('Bajo $')->assertDontSee('provider_places.price_lujoso');
        $this->withSession(['interface_locale' => 'en'])->get(route('proveedor.establecimientos.index'))
            ->assertOk()->assertSee('Luxury $$$$')->assertSee('Low $')->assertDontSee('provider_places.price_bajo');
    }

    public function test_catalogo_publico_usa_api_tambien_para_valoraciones(): void
    {
        Http::fake([
            'https://catalogo.test/api/catalogo/valoraciones/resumenes*' => Http::response(['data' => []]),
            'https://catalogo.test/api/catalogo/valoraciones/establecimiento/901?organizacion_id=1' => Http::response(['data' => [
                'valorable_type' => 'establecimiento', 'valorable_id' => '901', 'total_resenas' => 0, 'promedio_puntuacion' => 0,
                'distribucion_estrellas' => array_combine([5, 4, 3, 2, 1], array_map(fn ($estrella) => ['estrella' => $estrella, 'cantidad' => 0, 'porcentaje' => 0], [5, 4, 3, 2, 1])), 'valoraciones' => [],
            ]]),
            'https://catalogo.test/api/catalogo/establecimientos?busqueda=Museo&organizacion_id=1' => Http::response(['data' => ['data' => [$this->establecimiento()], 'total' => 1, 'per_page' => 15, 'current_page' => 1]]),
            'https://catalogo.test/api/catalogo/establecimientos/opciones?organizacion_id=1' => Http::response(['data' => $this->opciones()]),
            'https://catalogo.test/api/catalogo/establecimientos/901?organizacion_id=1' => Http::response(['data' => $this->establecimiento()]),
        ]);
        $respuesta = $this->get('/e/antonella-tours/catalogo/establecimientos?busqueda=Museo');
        $respuesta->assertOk()->assertSee('Museo remoto')->assertSee('https://catalogo.test/storage/establecimientos/portadas/museo.png', false);
        $this->get('/e/antonella-tours/catalogo/establecimientos/901')->assertOk()->assertSee('Museo remoto')->assertSee('09:00')->assertSee('https://catalogo.test/storage/establecimientos/galeria/foto.png', false)->assertDontSee('storage/https://', false);
        Http::assertSentCount(5);
        Http::assertNotSent(fn ($saliente) => $saliente->hasHeader('Authorization'));
        self::assertSame([], $this->consultas);
    }

    public function test_crea_con_cargas_binarias_antes_del_json(): void
    {
        $portada = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $galeria = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        Http::fake([
            'https://catalogo.test/api/proveedor/establecimientos/cargas/portada' => Http::response(['data' => ['id' => $portada]], 201),
            'https://catalogo.test/api/proveedor/establecimientos/cargas/galeria' => Http::response(['data' => ['id' => $galeria]], 201),
            'https://catalogo.test/api/proveedor/establecimientos' => Http::response(['data' => $this->establecimiento()], 201),
        ]);
        $this->actingAs($this->usuario())->post('/proveedor/establecimientos', $this->datos() + [
            'imagen_portada' => UploadedFile::fake()->image('portada.png'), 'galeria' => [UploadedFile::fake()->image('galeria.png')], 'proveedor_id' => '999',
        ])->assertRedirect(route('proveedor.establecimientos.index'))->assertSessionHas('exito');
        Http::assertSentCount(3);
        Http::assertSent(function ($saliente) use ($portada, $galeria): bool {
            if ($saliente->url() !== 'https://catalogo.test/api/proveedor/establecimientos') {
                return false;
            }
            self::assertSame($portada, $saliente['portada_carga']);
            self::assertSame([$galeria], $saliente['galeria_cargas']);
            self::assertFalse(isset($saliente['proveedor_id']));
            self::assertFalse(isset($saliente['_token']));

            return true;
        });
        $this->comprobarFirmas();
        self::assertSame([], $this->consultas);
    }

    public function test_actualiza_y_envia_estado_explicito_sin_consultar_tablas_locales(): void
    {
        Http::fake([
            'https://catalogo.test/api/proveedor/establecimientos/901' => Http::response(['data' => $this->establecimiento()]),
            'https://catalogo.test/api/proveedor/establecimientos/901/estado' => Http::response(['data' => $this->establecimiento()]),
        ]);
        $this->actingAs($this->usuario())->put('/proveedor/establecimientos/901', $this->datos())->assertRedirect(route('proveedor.establecimientos.index'));
        $this->from('/proveedor/establecimientos')->patch('/proveedor/establecimientos/901/toggle-estado', ['estado' => 'inactivo'])->assertRedirect('/proveedor/establecimientos');
        Http::assertSent(fn ($saliente) => $saliente->method() === 'PATCH' && $saliente->url() === 'https://catalogo.test/api/proveedor/establecimientos/901/estado' && $saliente['estado'] === 'inactivo');
        Http::assertSentCount(2);
        self::assertSame([], $this->consultas);
        $this->comprobarFirmas();
    }

    public function test_elimina_establecimiento_e_imagen_por_api(): void
    {
        Http::fake([
            'https://catalogo.test/api/proveedor/establecimientos/901' => fn ($saliente) => $saliente->method() === 'GET' ? Http::response(['data' => $this->establecimiento()]) : Http::response('', 204),
            'https://catalogo.test/api/proveedor/establecimientos/901/imagenes/51' => Http::response('', 204),
        ]);
        $this->actingAs($this->usuario())->delete('/proveedor/establecimientos/901/imagenes/51')->assertOk()->assertJsonPath('exito', true);
        $this->delete('/proveedor/establecimientos/901')->assertRedirect(route('proveedor.establecimientos.index'))->assertSessionHas('exito');
        Http::assertSentCount(3);
        self::assertSame([], $this->consultas);
    }

    public function test_422_remoto_mapea_campos_y_conserva_entrada(): void
    {
        Http::fake(['https://catalogo.test/api/proveedor/establecimientos/901' => Http::response(['errors' => ['categorias.0' => ['Privado'], 'horarios.lunes' => ['Privado']]], 422)]);
        $this->actingAs($this->usuario())->from('/proveedor/establecimientos/901/edit')->put('/proveedor/establecimientos/901', $this->datos())
            ->assertRedirect('/proveedor/establecimientos/901/edit')->assertSessionHasErrors(['categorias.0', 'horarios.lunes'])->assertSessionHasInput('nombre', 'Museo remoto');
        Http::assertSentCount(1);
    }

    public function test_fallo_de_carga_no_crea_establecimiento_ni_reintenta(): void
    {
        $intentos = 0;
        Http::fake(['https://catalogo.test/api/proveedor/establecimientos/cargas/portada' => static function () use (&$intentos): never {
            $intentos++;
            throw new ConnectionException('Fallo privado');
        }]);
        $this->actingAs($this->usuario())->from('/proveedor/establecimientos/create')->post('/proveedor/establecimientos', $this->datos() + ['imagen_portada' => UploadedFile::fake()->image('portada.png')])
            ->assertRedirect('/proveedor/establecimientos/create')->assertSessionHasErrors('catalogo')->assertSessionHasInput('nombre', 'Museo remoto');
        self::assertSame(1, $intentos);
        Http::assertNotSent(fn ($saliente) => $saliente->url() === 'https://catalogo.test/api/proveedor/establecimientos');
    }

    #[DataProvider('sinPermiso')]
    public function test_roles_sin_permiso_no_contactan_catalogo(?string $rol, int $codigo): void
    {
        Http::fake();
        if ($rol !== null) {
            $this->actingAs($this->usuario($rol));
        }
        foreach ([['GET', '/proveedor/establecimientos'], ['GET', '/proveedor/establecimientos/create'], ['GET', '/proveedor/establecimientos/901/edit'], ['POST', '/proveedor/establecimientos'], ['PUT', '/proveedor/establecimientos/901'], ['DELETE', '/proveedor/establecimientos/901']] as [$metodo, $uri]) {
            $this->call($metodo, $uri)->assertStatus($codigo);
        }
        Http::assertNothingSent();
    }

    public static function sinPermiso(): iterable
    {
        yield [null, 302];
        yield ['turista', 403];
        yield ['administrador', 403];
        yield ['operador_turistico', 403];
    }

    #[DataProvider('fallosRemotos')]
    public function test_errores_remotos_no_provocan_consultas_locales(int $remoto, int $esperado): void
    {
        Http::fake(['https://catalogo.test/api/proveedor/establecimientos/901' => Http::response(['message' => 'Error privado'], $remoto)]);
        $this->actingAs($this->usuario())->get('/proveedor/establecimientos/901/edit')->assertStatus($esperado)->assertDontSee('Error privado');
        self::assertSame([], $this->consultas);
        // Una consulta que recibe 503 se reintenta (3 intentos); el resto de errores no.
        Http::assertSentCount($remoto === 503 ? 3 : 1);
    }

    public static function fallosRemotos(): iterable
    {
        yield [404, 404];
        yield [403, 403];
        yield [401, 502];
        yield [503, 503];
        yield [302, 502];
    }

    public function test_validacion_local_rechaza_formulario_sin_portada_y_estado_invalido(): void
    {
        Http::fake();
        $this->actingAs($this->usuario())->post('/proveedor/establecimientos', $this->datos())->assertSessionHasErrors('imagen_portada');
        $this->patch('/proveedor/establecimientos/901/toggle-estado', ['estado' => 'borrado'])->assertSessionHasErrors('estado');
        Http::assertNothingSent();
    }

    public function test_fallo_en_escritura_final_no_se_reintenta_y_conserva_entrada(): void
    {
        $intentos = 0;
        Http::fake(['https://catalogo.test/api/proveedor/establecimientos/901' => static function () use (&$intentos): never {
            $intentos++;
            throw new ConnectionException('Fallo privado');
        }]);
        $this->actingAs($this->usuario())->from('/proveedor/establecimientos/901/edit')->put('/proveedor/establecimientos/901', $this->datos())
            ->assertRedirect('/proveedor/establecimientos/901/edit')->assertSessionHasErrors('catalogo')->assertSessionHasInput('nombre', 'Museo remoto');
        self::assertSame(1, $intentos);
    }

    public function test_respuesta_malformada_y_url_peligrosa_son_rechazadas(): void
    {
        $datos = $this->establecimiento();
        $datos['portada_url'] = 'javascript:alert(1)';
        Http::fake(['https://catalogo.test/api/proveedor/establecimientos/901' => Http::response(['data' => $datos])]);
        $this->actingAs($this->usuario())->get('/proveedor/establecimientos/901/edit')->assertStatus(502);
        Http::assertSentCount(1);
    }

    public function test_filtros_y_paginacion_se_envian_a_la_api(): void
    {
        Http::fake(function ($saliente) {
            if (str_contains($saliente->url(), '/valoraciones/resumenes')) {
                return Http::response(['data' => []]);
            }
            if (str_contains($saliente->url(), '/opciones')) {
                return Http::response(['data' => $this->opciones()]);
            }
            $pagina = ['data' => [$this->establecimiento()], 'total' => 31, 'per_page' => 15, 'current_page' => 2];

            return Http::response(str_contains($saliente->url(), '/api/proveedor/')
                ? ['data' => $pagina['data'], 'meta' => array_diff_key($pagina, ['data' => true])]
                : ['data' => $pagina]);
        });
        $filtros = 'destino_id=91&tipo=hotel&rango_precio=Medio&busqueda=Museo&page=2';
        $this->get('/e/antonella-tours/catalogo/establecimientos?'.$filtros.'&categoria_id=33&por_pagina=15')
            ->assertOk()->assertSee('/e/antonella-tours/catalogo/establecimientos?', false);
        $this->actingAs($this->usuario())->get('/proveedor/establecimientos?'.$filtros)->assertOk();
        foreach (Http::recorded() as [$saliente]) {
            if (str_contains($saliente->url(), '/opciones') || str_contains($saliente->url(), '/valoraciones/')) {
                continue;
            }
            parse_str(parse_url($saliente->url(), PHP_URL_QUERY), $query);
            self::assertSame('hotel', $query['tipo']);
            self::assertSame('Medio', $query['rango_precio']);
            self::assertSame('2', $query['page']);
            self::assertArrayNotHasKey('proveedor_id', $query);
        }
        Http::assertSentCount(5);
    }

    public function test_actualizacion_envia_horarios_vacios_como_objeto(): void
    {
        Http::fake(['https://catalogo.test/api/proveedor/establecimientos/901' => Http::response(['data' => $this->establecimiento()])]);
        $this->actingAs($this->usuario())->patch('/proveedor/establecimientos/901', $this->datos() + ['horarios' => []])
            ->assertRedirect(route('proveedor.establecimientos.index'));
        Http::assertSent(function ($saliente): bool {
            $datos = json_decode($saliente->body());
            self::assertInstanceOf(\stdClass::class, $datos->horarios);
            self::assertSame([], get_object_vars($datos->horarios));

            return true;
        });
        Http::assertSentCount(1);
    }

    private function comprobarFirmas(): void
    {
        foreach (Http::recorded() as [$saliente]) {
            $claims = JWT::decode(substr($saliente->header('Authorization')[0], 7), new Key($this->secreto, 'HS256'));
            self::assertSame('42', $claims->sub);
            self::assertSame('proveedor', $claims->rol);
            self::assertSame($saliente->method(), $claims->method);
            self::assertSame(hash('sha256', $saliente->body()), $claims->body_sha256);
            self::assertSame($saliente->header('Content-Type')[0], $claims->content_type);
            self::assertSame(substr($saliente->url(), strlen('https://catalogo.test')), $claims->target);
            self::assertFalse($saliente->hasHeader('Cookie'));
        }
    }
}
