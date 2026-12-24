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
class RutasCatalogoTest extends TestCase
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
            self::assertDoesNotMatchRegularExpression('/from "(?:rutas|ruta_paradas|atractivos|destinos|categorias_interes|imagenes|horarios)"/', $sql);
            $this->consultas[] = [$sql, $bindings];

            return [];
        });
        $this->app->make('db')->extend('pgsql', static fn () => $conexion);
        Http::preventStrayRequests();
    }

    private function usuario(string $rol = 'operador_turistico'): Usuario
    {
        $usuario = new Usuario;
        $usuario->setRawAttributes(['id' => 42, 'nombre' => 'Ana', 'apellido' => 'Operadora', 'rol' => $rol, 'estado' => 'activo']);
        $usuario->exists = true;

        return $usuario;
    }

    private function ruta(): array
    {
        $atractivo = ['id' => '31', 'nombre' => 'Museo remoto', 'descripcion' => 'Historia', 'costo_entrada' => '12.30', 'duracion_estimada_min' => 60, 'latitud' => '-13.5', 'longitud' => '-71.9'];

        return ['id' => '901', 'destino_id' => '91', 'nombre' => 'Ruta remota', 'descripcion' => 'Recorrido cultural',
            'distancia_km' => '2.50', 'duracion_estimada_min' => 120, 'estado' => 'activo',
            'imagen_portada' => 'rutas/portadas/ruta.png', 'portada_url' => 'https://catalogo.test/storage/rutas/portadas/ruta.png',
            'destino' => ['id' => '91', 'nombre' => 'Destino remoto', 'estado' => 'activo'], 'paradas_count' => 2, 'costo_entradas_referencial' => '12.50',
            'paradas' => [
                ['id' => '41', 'atractivo_id' => '31', 'orden' => 1, 'atractivo' => $atractivo],
                ['id' => '42', 'atractivo_id' => '32', 'orden' => 2, 'atractivo' => array_replace($atractivo, ['id' => '32', 'nombre' => 'Plaza remota', 'costo_entrada' => '0.20'])],
            ]];
    }

    private function opciones(): array
    {
        return ['destinos' => [['id' => '91', 'nombre' => 'Destino remoto', 'estado' => 'activo']],
            'atractivos_por_destino' => ['91' => [
                ['id' => '31', 'nombre' => 'Museo remoto', 'costo' => '12.30', 'duracion' => 60, 'latitud' => '-13.5', 'longitud' => '-71.9'],
                ['id' => '32', 'nombre' => 'Plaza remota', 'costo' => '0.20', 'duracion' => null, 'latitud' => null, 'longitud' => null],
            ]]];
    }

    private function datos(): array
    {
        return ['destino_id' => '91', 'nombre' => 'Ruta remota', 'descripcion' => 'Recorrido cultural', 'distancia_km' => '2.50', 'duracion_estimada_min' => '120', 'estado' => 'activo', 'paradas' => ['32', '31']];
    }

    public function test_pantallas_del_operador_consumen_api_y_opciones_sin_tablas_locales(): void
    {
        Http::fake([
            'https://catalogo.test/api/operador/rutas' => Http::response(['data' => [$this->ruta()], 'meta' => ['total' => 1, 'per_page' => 15, 'current_page' => 1]]),
            'https://catalogo.test/api/operador/rutas/opciones*' => Http::response(['data' => $this->opciones()]),
            'https://catalogo.test/api/operador/rutas/901/opciones' => Http::response(['data' => $this->opciones()]),
            'https://catalogo.test/api/operador/rutas/901' => Http::response(['data' => $this->ruta()]),
        ]);
        $this->actingAs($this->usuario())->get('/operador/rutas')->assertOk()->assertSee('Ruta remota')
            ->assertSee('https://catalogo.test/storage/rutas/portadas/ruta.png', false)->assertSee('name="estado" value="inactivo"', false);
        $this->get('/operador/rutas/create?destino_id=91')->assertOk()->assertSee('Museo remoto')->assertSee('google.maps', false);
        $this->get('/operador/rutas/901/edit')->assertOk()->assertSee('Ruta remota')->assertSee('Plaza remota');
        Http::assertSentCount(5);
        self::assertSame([], $this->consultas);
        $this->comprobarFirmas();
    }

    public function test_catalogo_y_detalle_preservan_paradas_enlaces_costos_y_mapas(): void
    {
        Http::fake([
            'https://catalogo.test/api/catalogo/rutas?buscar=cultural&organizacion_id=1' => Http::response(['data' => ['data' => [$this->ruta()], 'total' => 1, 'per_page' => 12, 'current_page' => 1]]),
            'https://catalogo.test/api/catalogo/rutas/opciones?organizacion_id=1' => Http::response(['data' => ['destinos' => $this->opciones()['destinos']]]),
            'https://catalogo.test/api/catalogo/rutas/901?organizacion_id=1' => Http::response(['data' => $this->ruta()]),
        ]);
        $this->get('/e/antonella-tours/catalogo/rutas?buscar=cultural')->assertOk()->assertSee('Ruta remota')->assertSee('12.50');
        $this->get('/e/antonella-tours/catalogo/rutas/901')->assertOk()->assertSee('Museo remoto')->assertSee('Plaza remota')
            ->assertSee('/e/antonella-tours/catalogo/atractivos/31', false)->assertSee('https://catalogo.test/storage/rutas/portadas/ruta.png', false);
        self::assertSame([], $this->consultas);
        Http::assertSentCount(3);
        Http::assertNotSent(fn ($request) => $request->hasHeader('Authorization'));
    }

    public function test_creacion_sube_portada_y_envia_paradas_ordenadas_sin_identidad_del_formulario(): void
    {
        $carga = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        Http::fake([
            'https://catalogo.test/api/operador/rutas/cargas/portada' => Http::response(['data' => ['id' => $carga]], 201),
            'https://catalogo.test/api/operador/rutas' => Http::response(['data' => $this->ruta()], 201),
        ]);
        $this->actingAs($this->usuario())->post('/operador/rutas', $this->datos() + ['imagen_portada' => UploadedFile::fake()->image('portada.png'), 'operador_id' => '999'])
            ->assertRedirect(route('operador.rutas.index'))->assertSessionHasNoErrors();
        Http::assertSent(function ($request) use ($carga): bool {
            if ($request->url() !== 'https://catalogo.test/api/operador/rutas') {
                return false;
            }
            self::assertSame(['32', '31'], $request['paradas']);
            self::assertSame($carga, $request['portada_carga']);
            self::assertFalse(isset($request['operador_id']));
            self::assertFalse(isset($request['quitar_portada']));
            self::assertSame('2.50', $request['distancia_km']);

            return true;
        });
        Http::assertSentCount(2);
        self::assertSame([], $this->consultas);
        $this->comprobarFirmas();
    }

    public function test_portada_es_opcional_y_edicion_envia_quitar_portada_booleano(): void
    {
        Http::fake([
            'https://catalogo.test/api/operador/rutas' => Http::response(['data' => $this->ruta()], 201),
            'https://catalogo.test/api/operador/rutas/901' => Http::response(['data' => $this->ruta()]),
        ]);
        $this->actingAs($this->usuario())->post('/operador/rutas', $this->datos())->assertSessionHasNoErrors();
        $this->put('/operador/rutas/901', $this->datos() + ['quitar_portada' => '1'])->assertRedirect(route('operador.rutas.index'))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request->method() === 'PATCH' && $request['quitar_portada'] === true);
        Http::assertSentCount(2);
        self::assertSame([], $this->consultas);
        $this->comprobarFirmas();
    }

    public function test_estado_explicito_y_eliminacion_usan_api(): void
    {
        Http::fake([
            'https://catalogo.test/api/operador/rutas/901/estado' => Http::response(['data' => $this->ruta()]),
            'https://catalogo.test/api/operador/rutas/901' => fn ($request) => $request->method() === 'GET' ? Http::response(['data' => $this->ruta()]) : Http::response('', 204),
        ]);
        $this->actingAs($this->usuario())->patch('/operador/rutas/901/toggle-estado', ['estado' => 'inactivo'])->assertRedirect();
        $this->delete('/operador/rutas/901')->assertRedirect(route('operador.rutas.index'))->assertSessionHas('exito');
        Http::assertSent(fn ($request) => $request->method() === 'PATCH' && $request['estado'] === 'inactivo');
        Http::assertSentCount(3);
        self::assertSame([], $this->consultas);
        $this->comprobarFirmas();
    }

    public function test_errores_remotos_conservan_entrada_y_mapean_paradas_y_portada(): void
    {
        Http::fake(['https://catalogo.test/api/operador/rutas/901' => Http::response(['errors' => ['paradas.0' => ['Privado'], 'portada_carga' => ['Privado']]], 422)]);
        $this->actingAs($this->usuario())->from('/operador/rutas/901/edit')->put('/operador/rutas/901', $this->datos())
            ->assertRedirect('/operador/rutas/901/edit')->assertSessionHasErrors(['paradas.0', 'imagen_portada'])->assertSessionHasInput('nombre', 'Ruta remota');
        Http::assertSentCount(1);
    }

    #[DataProvider('fallosRemotos')]
    public function test_fallos_remotos_no_consultan_catalogo_local(int $remoto, int $esperado): void
    {
        Http::fake(['https://catalogo.test/api/operador/rutas/901' => Http::response(['message' => 'Privado'], $remoto)]);
        $this->actingAs($this->usuario())->get('/operador/rutas/901/edit')->assertStatus($esperado);
        self::assertSame([], $this->consultas);
        // Una consulta que recibe 503 se reintenta (3 intentos); el resto de errores no.
        Http::assertSentCount($remoto === 503 ? 3 : 1);
    }

    public static function fallosRemotos(): iterable
    {
        yield [403, 403];
        yield [404, 404];
        yield [401, 502];
        yield [503, 503];
        yield [302, 502];
    }

    public function test_timeout_no_reintenta_escritura_y_conserva_formulario(): void
    {
        $intentos = 0;
        Http::fake(['https://catalogo.test/api/operador/rutas/901' => static function () use (&$intentos): never {
            $intentos++;
            throw new ConnectionException('Privado');
        }]);
        $this->actingAs($this->usuario())->from('/operador/rutas/901/edit')->put('/operador/rutas/901', $this->datos())
            ->assertRedirect('/operador/rutas/901/edit')->assertSessionHasErrors('catalogo')->assertSessionHasInput('nombre', 'Ruta remota');
        self::assertSame(1, $intentos);
    }

    public function test_fallo_de_carga_no_envia_creacion(): void
    {
        Http::fake(['https://catalogo.test/api/operador/rutas/cargas/portada' => Http::response([], 503)]);
        $this->actingAs($this->usuario())->from('/operador/rutas/create')->post('/operador/rutas', $this->datos() + ['imagen_portada' => UploadedFile::fake()->image('portada.png')])
            ->assertRedirect('/operador/rutas/create')->assertSessionHasErrors('catalogo');
        Http::assertSentCount(1);
    }

    public function test_validacion_local_rechaza_paradas_repetidas_y_estado_invalido(): void
    {
        Http::fake();
        $this->actingAs($this->usuario())->post('/operador/rutas', array_replace($this->datos(), ['paradas' => ['31', '31']]))->assertSessionHasErrors('paradas.0');
        $this->patch('/operador/rutas/901/toggle-estado', ['estado' => 'eliminada'])->assertSessionHasErrors('estado');
        Http::assertNothingSent();
    }

    #[DataProvider('rolesNoPermitidos')]
    public function test_roles_no_permitidos_no_contactan_api(?string $rol, int $status): void
    {
        Http::fake();
        if ($rol !== null) {
            $this->actingAs($this->usuario($rol));
        }
        foreach ([['GET', '/operador/rutas'], ['GET', '/operador/rutas/create'], ['GET', '/operador/rutas/901/edit'], ['POST', '/operador/rutas'], ['PUT', '/operador/rutas/901'], ['PATCH', '/operador/rutas/901/toggle-estado'], ['DELETE', '/operador/rutas/901']] as [$method, $uri]) {
            $this->call($method, $uri)->assertStatus($status);
        }
        Http::assertNothingSent();
    }

    public static function rolesNoPermitidos(): iterable
    {
        yield [null, 302];
        yield ['turista', 403];
        yield ['proveedor', 403];
        yield ['administrador', 403];
    }

    public function test_respuesta_con_url_peligrosa_se_rechaza(): void
    {
        $ruta = $this->ruta();
        $ruta['portada_url'] = 'javascript:alert(1)';
        Http::fake(['https://catalogo.test/api/operador/rutas/901' => Http::response(['data' => $ruta])]);
        $this->actingAs($this->usuario())->get('/operador/rutas/901/edit')->assertStatus(502);
    }

    public function test_filtros_publicos_y_privados_y_enlaces_de_paginacion_se_conservan(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/opciones')) {
                return Http::response(['data' => $this->opciones()]);
            }
            $pagina = ['data' => [$this->ruta()], 'total' => 40, 'per_page' => 15, 'current_page' => 2];

            return Http::response(str_contains($request->url(), '/api/operador/')
                ? ['data' => $pagina['data'], 'meta' => array_diff_key($pagina, ['data' => true])]
                : ['data' => $pagina]);
        });
        $this->get('/e/antonella-tours/catalogo/rutas?destino_id=91&buscar=cultural&duracion_min=60&duracion_max=180&costo_min=10&costo_max=20&distancia_max=5&por_pagina=15&page=2')
            ->assertOk()->assertSee('/e/antonella-tours/catalogo/rutas?', false);
        $this->actingAs($this->usuario())->get('/operador/rutas?destino_id=91&estado=inactivo&buscar=cultural&por_pagina=20&page=2')->assertOk();
        Http::assertSent(function ($request): bool {
            if (! str_contains($request->url(), '/api/catalogo/rutas?')) {
                return false;
            }
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            self::assertSame('60', $query['duracion_min']);
            self::assertSame('180', $query['duracion_max']);
            self::assertSame('20', $query['costo_max']);
            self::assertSame('5', $query['distancia_max']);
            self::assertSame('2', $query['page']);

            return true;
        });
        Http::assertSent(function ($request): bool {
            if (! str_contains($request->url(), '/api/operador/rutas?')) {
                return false;
            }
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

            return $query['estado'] === 'inactivo' && $query['por_pagina'] === '20' && $query['page'] === '2';
        });
        Http::assertSentCount(4);
        self::assertSame([], $this->consultas);
    }

    public function test_operador_inactivo_no_envia_identidad_a_catalogo(): void
    {
        Http::fake();
        $usuario = $this->usuario();
        $usuario->estado = 'inactivo';
        $this->actingAs($usuario)->get('/operador/rutas')->assertRedirect()->assertSessionHasErrors();
        Http::assertNothingSent();
    }

    private function comprobarFirmas(): void
    {
        foreach (Http::recorded() as [$request]) {
            $claims = JWT::decode(substr($request->header('Authorization')[0], 7), new Key($this->secreto, 'HS256'));
            self::assertSame('42', $claims->sub);
            self::assertSame('operador_turistico', $claims->rol);
            self::assertSame($request->method(), $claims->method);
            self::assertSame(hash('sha256', $request->body()), $claims->body_sha256);
            self::assertSame(substr($request->url(), strlen('https://catalogo.test')), $claims->target);
            self::assertFalse($request->hasHeader('Cookie'));
        }
    }
}
