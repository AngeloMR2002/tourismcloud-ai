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
class AtractivosConsultasHttpTest extends TestCase
{
    private string $secreto;

    private array $registros = [];

    private array $consumidas = [];

    private array $consultas = [];

    private bool $propio = true;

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
            ->setConstructorArgs([static fn () => throw new LogicException('PDO prohibido.')])
            ->onlyMethods(['select'])->getMock();
        $conexion->method('select')->willReturnCallback(function ($sql, $bindings = []): array {
            $this->consultas[] = [$sql, $bindings];
            if (str_contains($sql, 'from "atractivos"')) {
                self::assertStringContainsString('"atractivos"."deleted_at" is null', $sql);
                $vacio = in_array(999, $bindings) || (! $this->activo && in_array('activo', $bindings))
                    || (! $this->propio && str_contains($sql, '"operador_id"'));
                if (str_contains($sql, 'count(*)')) {
                    return [(object) ['aggregate' => $vacio ? 0 : 1]];
                }

                return $vacio ? [] : [(object) [
                    'id' => 7, 'destino_id' => 9, 'nombre' => 'Museo', 'descripcion' => 'Historia',
                    'estado' => $this->activo ? 'activo' : 'inactivo', 'costo_entrada' => '12.30',
                    'duracion_estimada_min' => 60, 'latitud' => '-13.5', 'longitud' => '-71.9',
                    'imagen_portada' => 'atractivos/portadas/museo.jpg', 'deleted_at' => null,
                ]];
            }
            if (str_contains($sql, 'from "destinos"')) {
                if (str_contains($sql, 'select exists')) {
                    self::assertContains('42', $bindings);

                    return [(object) ['exists' => $this->propio]];
                }

                return [(object) ['id' => 9, 'nombre' => 'Cusco', 'estado' => 'inactivo', 'operador_id' => 42]];
            }
            if (str_contains($sql, 'from "categorias_interes"')) {
                return [(object) ['id' => 3, 'nombre' => 'Cultura', 'pivot_atractivo_id' => 7, 'pivot_categoria_id' => 3]];
            }
            if (str_contains($sql, 'from "imagenes"')) {
                return [(object) ['id' => 5, 'entidad_tipo' => 'atractivo', 'entidad_id' => 7, 'url' => 'atractivos/galeria/museo.jpg', 'orden' => 0, 'alt_text' => 'Museo']];
            }
            if (str_contains($sql, 'from "horarios"')) {
                return [(object) ['dia' => 'lunes', 'hora_inicio' => '09:00:00', 'hora_fin' => '18:00:00']];
            }
            throw new LogicException('Consulta no prevista: '.$sql);
        });
        $this->app->make('db')->extend('pgsql', static fn () => $conexion);
    }

    public function test_publico_aplica_filtros_orden_y_paginacion(): void
    {
        $this->getJson('/api/catalogo/atractivos?destino_id=9&categoria_id=3&busqueda=Museo&costo_min=0&costo_max=30&duracion_min=15&duracion_max=90&por_pagina=9')
            ->assertOk()->assertJsonPath('data.per_page', 9)->assertJsonPath('data.data.0.nombre', 'Museo')
            ->assertJsonPath('data.data.0.categorias.0.nombre', 'Cultura');
        [$sql, $bindings] = $this->consultas[0];
        foreach (['"estado" = ?', '"destino_id" = ?', '"categorias_interes"."id" = ?', '"nombre"::text ilike ?', '"descripcion"::text ilike ?', '"costo_entrada" >= ?', '"costo_entrada" <= ?', '"duracion_estimada_min" >= ?', '"duracion_estimada_min" <= ?'] as $fragmento) {
            self::assertStringContainsString($fragmento, $sql);
        }
        self::assertContains('activo', $bindings);
        self::assertContains('%Museo%', $bindings);
        self::assertStringContainsString('order by "nombre" asc, "id" asc', $this->consultas[1][0]);
    }

    public function test_detalle_incluye_relaciones_horarios_y_urls(): void
    {
        config()->set('filesystems.disks.public.url', 'https://catalogo.test/storage');
        $this->getJson('/api/catalogo/atractivos/7')->assertOk()->assertJsonPath('data.id', '7')
            ->assertJsonPath('data.destino.nombre', 'Cusco')->assertJsonPath('data.costo_entrada', '12.30')
            ->assertJsonPath('data.horarios.lunes.abre', '09:00')->assertJsonPath('data.horarios.lunes.cierra', '18:00')
            ->assertJsonPath('data.portada_url', 'https://catalogo.test/storage/atractivos/portadas/museo.jpg')
            ->assertJsonPath('data.imagenes.0.url', 'https://catalogo.test/storage/atractivos/galeria/museo.jpg')
            ->assertJsonMissingPath('data.destino.operador_id')->assertJsonMissingPath('data.valoraciones');
    }

    public function test_opciones_publicas_devuelven_destinos_y_categorias_sin_identidad(): void
    {
        $this->getJson('/api/catalogo/atractivos/opciones')->assertOk()
            ->assertJsonPath('data.destinos.0.nombre', 'Cusco')->assertJsonPath('data.categorias.0.nombre', 'Cultura');
        self::assertStringNotContainsString('"operador_id" = ?', $this->consultas[0][0]);
    }

    public function test_imagen_publica_se_sirve_sin_enlace_storage_ni_sesion(): void
    {
        $disco = Storage::fake('public');
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aDusAAAAASUVORK5CYII=');
        $disco->put('atractivos/portadas/prueba.png', $bytes);
        $this->get('/storage/atractivos/portadas/prueba.png')->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertStreamedContent($bytes);
        $this->get('/storage/atractivos/portadas/ausente.png')->assertNotFound();
        $this->get('/storage/atractivos/cargas/prueba.png')->assertForbidden();
        $this->get('/storage/atractivos/portadas/prueba.svg')->assertForbidden();
        self::assertSame([], $this->consultas);
    }

    public function test_publico_no_muestra_inactivos_ni_inexistentes(): void
    {
        $this->activo = false;
        $this->getJson('/api/catalogo/atractivos/7')->assertNotFound();
        $this->getJson('/api/catalogo/atractivos?estado=inactivo&solo_activos=0')->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson('/api/catalogo/atractivos/999')->assertNotFound();
    }

    public function test_operador_lista_propios_inactivos_e_ignora_suplantacion(): void
    {
        $this->activo = false;
        $this->enviar('/api/operador/atractivos?operador_id=999&destino_id=9&busqueda=Museo')->assertOk()
            ->assertJsonPath('meta.per_page', 20)->assertJsonPath('data.0.estado', 'inactivo');
        [$sql, $bindings] = $this->consultas[0];
        self::assertStringContainsString('"operador_id" = ?', $sql);
        self::assertContains('42', $bindings);
        self::assertNotContains('999', $bindings);
        self::assertNotContains('activo', $bindings);
    }

    public function test_operador_ajeno_no_accede_al_detalle_ni_al_listado(): void
    {
        $this->propio = false;
        $this->enviar('/api/operador/atractivos/7')->assertForbidden();
        $this->enviar('/api/operador/atractivos')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_operador_consulta_propio_inactivo_y_opciones(): void
    {
        $this->activo = false;
        $this->enviar('/api/operador/atractivos/7')->assertOk()->assertJsonPath('data.estado', 'inactivo');
        $this->enviar('/api/operador/atractivos/999')->assertNotFound();
        $this->enviar('/api/operador/atractivos/opciones')->assertOk()
            ->assertJsonPath('data.destinos.0.estado', 'inactivo')->assertJsonPath('data.categorias.0.nombre', 'Cultura');
        $destinos = array_values(array_filter($this->consultas, fn ($consulta) => str_contains($consulta[0], 'from "destinos"') && str_contains($consulta[0], 'order by')));
        self::assertSame(['42', '1'], $destinos[0][1]);
    }

    public function test_rutas_privadas_exigen_firma_antes_de_consultar(): void
    {
        foreach (['', '/7', '/opciones'] as $sufijo) {
            $this->getJson('/api/operador/atractivos'.$sufijo)->assertUnauthorized();
        }
        self::assertSame([], $this->consultas);
    }

    #[DataProvider('filtrosInvalidos')]
    public function test_filtros_invalidos_devuelven_422(string $query, string $campo): void
    {
        $this->getJson('/api/catalogo/atractivos?'.$query)->assertUnprocessable()->assertJsonValidationErrors($campo);
        self::assertSame([], $this->consultas);
    }

    public static function filtrosInvalidos(): iterable
    {
        yield ['page=0', 'page'];
        yield ['por_pagina=1000', 'por_pagina'];
        yield ['destino_id=0', 'destino_id'];
        yield ['categoria_id=-1', 'categoria_id'];
        yield ['busqueda[]=x', 'busqueda'];
        yield ['costo_min=-1', 'costo_min'];
        yield ['costo_min=30&costo_max=10', 'costo_max'];
        yield ['duracion_min=90&duracion_max=15', 'duracion_max'];
        yield ['duracion_min=14401', 'duracion_min'];
    }

    public function test_no_valida_rol_pero_rechaza_firma_para_otra_uri(): void
    {
        $this->enviar('/api/operador/atractivos', ['rol' => 'turista', 'estado' => 'inactivo'])->assertOk();
        $antes = count($this->consultas);
        $this->enviar('/api/operador/atractivos', ['target' => '/api/operador/atractivos/7'])->assertUnauthorized();
        self::assertSame($antes, count($this->consultas));
    }

    private function enviar(string $uri, array $claims = [])
    {
        $token = JWT::encode(array_replace([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo',
            'sub' => '42', 'rol' => 'operador_turistico', 'estado' => 'activo', 'org' => '1',
            'iat' => time(), 'exp' => time() + 30, 'jti' => bin2hex(random_bytes(16)),
            'method' => 'GET', 'target' => $uri, 'content_type' => '', 'body_sha256' => hash('sha256', ''),
        ], $claims), $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);

        return $this->call('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token]);
    }
}
