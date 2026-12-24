<?php

namespace Tests\Feature;

use Firebase\JWT\JWT;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Tests\TestCase;

/** HTTP, firma, validaciones y Eloquent reales; transporte SQL y caché simulados. */
#[AllowMockObjectsWithoutExpectations]
class EstablecimientosConsultasHttpTest extends TestCase
{
    private string $secreto;

    private ?string $proveedor = '42';

    private array $consumidas = [];

    private array $consultas = [];

    private bool $eliminado = false;

    private bool $activo = true;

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
        $this->secreto = bin2hex(random_bytes(48));
        config()->set([
            'app.debug' => false,
            'identidad_firmada.secreto' => $this->secreto,
            'cache.stores.afirmaciones' => ['driver' => 'database', 'connection' => 'pgsql_afirmaciones', 'table' => 'identidad_afirmaciones_cache'],
            'database.default' => 'pgsql',
            'database.connections.pgsql' => ['driver' => 'pgsql', 'database' => 'solo_simulacion'],
        ]);

        $this->configurarConsultas();

        $conexionCache = $this->createStub(PostgresConnection::class);
        $conexionCache->method('getName')->willReturn('pgsql_afirmaciones');
        $conexionCache->method('getDriverName')->willReturn('pgsql');
        $conexionCache->method('getDatabaseName')->willReturn('tourism_catalogo');
        $conexionCache->method('getConfig')->willReturn([\PDO::ATTR_PERSISTENT => false]);
        $conexionCache->method('transactionLevel')->willReturn(0);
        $almacen = $this->createMock(DatabaseStore::class);
        $almacen->method('getConnection')->willReturn($conexionCache);
        $almacen->method('add')->willReturnCallback(function ($clave): bool {
            if (isset($this->consumidas[$clave])) {
                return false;
            }
            $this->consumidas[$clave] = true;

            return true;
        });
        $cache = $this->createMock(CacheManager::class);
        $cache->method('store')->with('afirmaciones')->willReturn(new Repository($almacen));
        Cache::swap($cache);
    }

    private function configurarConsultas(): void
    {
        $conexion = $this->getMockBuilder(PostgresConnection::class)
            ->setConstructorArgs([static fn () => throw new LogicException('PDO prohibido en esta suite.')])
            ->onlyMethods(['select'])->getMock();
        $conexion->method('select')->willReturnCallback(function ($sql, $bindings = []): array {
            $this->consultas[] = [$sql, $bindings];
            if (str_contains($sql, 'from "establecimientos"')) {
                self::assertStringContainsString('"establecimientos"."deleted_at" is null', $sql);
                $vacio = $this->eliminado || in_array('999', $bindings, true)
                    || (! $this->activo && in_array('activo', $bindings, true))
                    || (str_contains($sql, '"proveedor_id" = ?') && $this->proveedor !== '42');
                if (str_contains($sql, 'count(*)')) {
                    return [(object) ['aggregate' => $vacio ? 0 : 1]];
                }

                return $vacio ? [] : [(object) [
                    'id' => 7, 'destino_id' => 9, 'proveedor_id' => $this->proveedor, 'nombre' => 'Hotel de prueba',
                    'descripcion' => 'Alojamiento céntrico', 'direccion' => 'Calle 123', 'tipo' => 'hotel', 'rango_precio' => 'Medio',
                    'estado' => $this->activo ? 'activo' : 'inactivo', 'latitud' => '-13.5', 'longitud' => '-71.9',
                    'imagen_portada' => 'establecimientos/portadas/hotel.jpg', 'deleted_at' => null,
                ]];
            }
            if (str_contains($sql, 'from "destinos"')) {
                return [(object) ['id' => 9, 'nombre' => 'Cusco', 'estado' => 'inactivo', 'operador_id' => 99]];
            }
            if (str_contains($sql, 'from "categorias_interes"')) {
                return [(object) ['id' => 3, 'nombre' => 'Cultura', 'pivot_establecimiento_id' => 7, 'pivot_categoria_id' => 3]];
            }
            if (str_contains($sql, 'from "imagenes"')) {
                self::assertContains('establecimiento', $bindings);

                return [(object) ['id' => 5, 'entidad_tipo' => 'establecimiento', 'entidad_id' => 7,
                    'url' => 'establecimientos/galeria/hotel.jpg', 'orden' => 0, 'alt_text' => 'Hotel']];
            }
            if (str_contains($sql, 'from "horarios"')) {
                self::assertStringContainsString('"establecimiento_id" = ?', $sql);

                return [(object) ['dia' => 'lunes', 'hora_inicio' => '09:00:00', 'hora_fin' => '18:00:00']];
            }
            throw new LogicException('Consulta no prevista.');
        });
        $this->app->make('db')->extend('pgsql', static fn () => $conexion);
    }

    public function test_catalogo_publico_aplica_todos_los_filtros_y_conserva_envoltura(): void
    {
        $this->getJson('/api/catalogo/establecimientos?destino_id=9&categoria_id=3&tipo=hotel&rango_precio=Medio&busqueda=Hotel&por_pagina=9')
            ->assertOk()->assertJsonPath('data.per_page', 9)->assertJsonPath('data.data.0.nombre', 'Hotel de prueba')
            ->assertJsonPath('data.data.0.tipo', 'hotel')->assertJsonPath('data.data.0.rango_precio', 'Medio')
            ->assertJsonMissingPath('data.data.0.proveedor_id');
        [$sql, $bindings] = $this->consultas[0];
        foreach (['"estado" = ?', '"destino_id" = ?', '"tipo" = ?', '"rango_precio" = ?',
            '"categorias_interes"."id" = ?', '"nombre"::text ilike ?', '"descripcion"::text ilike ?', '"direccion"::text ilike ?'] as $fragmento) {
            self::assertStringContainsString($fragmento, $sql);
        }
        self::assertContains('activo', $bindings);
        self::assertContains('%Hotel%', $bindings);
        self::assertStringContainsString('order by "nombre" asc, "id" asc', $this->consultas[1][0]);
    }

    public function test_paginacion_por_defecto_y_enlaces_conservan_filtros(): void
    {
        $this->getJson('/api/catalogo/establecimientos?tipo=hotel')->assertOk()->assertJsonPath('data.per_page', 15)
            ->assertJsonPath('data.current_page', 1)->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.first_page_url', 'http://localhost/api/catalogo/establecimientos?tipo=hotel&page=1');
    }

    public function test_detalle_publico_incluye_relaciones_sin_datos_de_usuarios(): void
    {
        config()->set('filesystems.disks.public.url', 'https://catalogo.test/storage');
        $this->getJson('/api/catalogo/establecimientos/7')->assertOk()->assertJsonPath('data.id', '7')
            ->assertJsonPath('data.destino.nombre', 'Cusco')->assertJsonPath('data.direccion', 'Calle 123')
            ->assertJsonPath('data.categorias.0.nombre', 'Cultura')
            ->assertJsonPath('data.portada_url', 'https://catalogo.test/storage/establecimientos/portadas/hotel.jpg')
            ->assertJsonPath('data.imagenes.0.url', 'https://catalogo.test/storage/establecimientos/galeria/hotel.jpg')
            ->assertJsonPath('data.horarios.lunes.abre', '09:00')->assertJsonPath('data.horarios.lunes.cierra', '18:00')
            ->assertJsonMissingPath('data.proveedor_id')->assertJsonMissingPath('data.destino.operador_id')
            ->assertJsonMissingPath('data.valoraciones');
    }

    public function test_inactivos_no_son_publicos_pero_si_visibles_para_su_proveedor(): void
    {
        $this->activo = false;
        $this->getJson('/api/catalogo/establecimientos/7')->assertNotFound();
        $this->getJson('/api/catalogo/establecimientos?estado=inactivo&solo_activos=0&proveedor_id=42')
            ->assertOk()->assertJsonCount(0, 'data.data');
        $this->enviar('/api/proveedor/establecimientos/7')->assertOk()->assertJsonPath('data.estado', 'inactivo')
            ->assertJsonPath('data.proveedor_id', '42');
    }

    public function test_listado_proveedor_usa_identidad_firmada_y_ignora_suplantacion(): void
    {
        $this->enviar('/api/proveedor/establecimientos?proveedor_id=999&destino_id=9&tipo=hotel&rango_precio=Medio&busqueda=Hotel')
            ->assertOk()->assertJsonPath('meta.per_page', 20)->assertJsonPath('data.0.proveedor_id', '42');
        [$sql, $bindings] = $this->consultas[0];
        self::assertStringContainsString('"proveedor_id" = ?', $sql);
        self::assertStringNotContainsString('"operador_id"', $sql);
        self::assertContains('42', $bindings);
        self::assertNotContains('999', $bindings);
        self::assertNotContains('activo', $bindings);
    }

    #[DataProvider('propietariosAjenos')]
    public function test_proveedor_no_puede_consultar_registros_ajenos_o_sin_proveedor(?string $proveedor): void
    {
        $this->proveedor = $proveedor;
        $this->enviar('/api/proveedor/establecimientos/7')->assertForbidden();
        $this->enviar('/api/proveedor/establecimientos')->assertOk()->assertJsonCount(0, 'data');
    }

    public static function propietariosAjenos(): iterable
    {
        yield 'otro proveedor' => ['43'];
        yield 'sin proveedor' => [null];
    }

    public function test_opciones_publicas_y_privadas_incluyen_todos_los_destinos(): void
    {
        foreach (['/api/catalogo/establecimientos/opciones', '/api/proveedor/establecimientos/opciones'] as $ruta) {
            $respuesta = str_contains($ruta, '/proveedor/') ? $this->enviar($ruta) : $this->getJson($ruta);
            $respuesta->assertOk()->assertJsonPath('data.destinos.0.estado', 'inactivo')
                ->assertJsonPath('data.categorias.0.nombre', 'Cultura')->assertJsonMissingPath('data.destinos.0.operador_id');
        }
        foreach ($this->consultas as [$sql, $bindings]) {
            // Solo el filtro de empresa del panel; nunca el del operador.
            self::assertContains($bindings, [[], ['1']]);
            self::assertStringNotContainsString('"operador_id" = ?', $sql);
        }
    }

    public function test_eliminados_logicamente_e_inexistentes_devuelven_404(): void
    {
        $this->getJson('/api/catalogo/establecimientos/999')->assertNotFound();
        $this->enviar('/api/proveedor/establecimientos/999')->assertNotFound();
        $this->eliminado = true;
        $this->getJson('/api/catalogo/establecimientos/7')->assertNotFound();
        $this->enviar('/api/proveedor/establecimientos/7')->assertNotFound();
    }

    public function test_identificadores_fuera_de_bigint_no_consultan_base(): void
    {
        $this->getJson('/api/catalogo/establecimientos/9223372036854775808')->assertNotFound();
        $this->enviar('/api/proveedor/establecimientos/9223372036854775808')->assertNotFound();
        self::assertSame([], $this->consultas);
    }

    public function test_rutas_privadas_rechazan_firma_ausente_antes_de_consultar(): void
    {
        foreach (['', '/7', '/opciones'] as $sufijo) {
            $this->getJson('/api/proveedor/establecimientos'.$sufijo)->assertUnauthorized();
        }
        self::assertSame([], $this->consultas);
    }

    public function test_imagenes_publicas_no_requieren_enlace_storage_y_cargas_siguen_privadas(): void
    {
        $disco = Storage::fake('public');
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aDusAAAAASUVORK5CYII=');
        $disco->put('establecimientos/portadas/prueba.png', $bytes);
        $this->get('/storage/establecimientos/portadas/prueba.png')->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertStreamedContent($bytes);
        $this->get('/storage/establecimientos/portadas/ausente.png')->assertNotFound();
        $this->get('/storage/establecimientos/cargas/prueba.png')->assertForbidden();
        $this->get('/storage/establecimientos/portadas/prueba.svg')->assertForbidden();
        self::assertSame([], $this->consultas);
    }

    public function test_firma_no_admite_otra_uri_y_no_duplica_validacion_del_rol(): void
    {
        $this->enviar('/api/proveedor/establecimientos', ['rol' => 'turista', 'estado' => 'inactivo'])->assertOk();
        $antes = count($this->consultas);
        $this->enviar('/api/proveedor/establecimientos', ['target' => '/api/proveedor/establecimientos/7'])->assertUnauthorized();
        self::assertSame($antes, count($this->consultas));
    }

    #[DataProvider('filtrosInvalidos')]
    public function test_filtros_invalidos_devuelven_422_antes_de_consultar(string $query, string $campo): void
    {
        $this->getJson('/api/catalogo/establecimientos?'.$query)->assertUnprocessable()->assertJsonValidationErrors($campo);
        self::assertSame([], $this->consultas);
    }

    public static function filtrosInvalidos(): iterable
    {
        yield ['page=0', 'page'];
        yield ['por_pagina=1000', 'por_pagina'];
        yield ['destino_id=0', 'destino_id'];
        yield ['categoria_id=-1', 'categoria_id'];
        yield ['busqueda[]=x', 'busqueda'];
        yield ['busqueda='.str_repeat('a', 101), 'busqueda'];
        yield ['tipo=bar', 'tipo'];
        yield ['rango_precio=barato', 'rango_precio'];
        yield ['destino_id=9223372036854775808', 'destino_id'];
    }

    private function enviar(string $uri, array $claims = [])
    {
        $token = JWT::encode(array_replace([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo',
            'sub' => '42', 'rol' => 'proveedor', 'estado' => 'activo', 'org' => '1',
            'iat' => time(), 'exp' => time() + 30, 'jti' => bin2hex(random_bytes(16)),
            'method' => 'GET', 'target' => $uri, 'content_type' => '', 'body_sha256' => hash('sha256', ''),
        ], $claims), $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);

        return $this->call('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token]);
    }
}
