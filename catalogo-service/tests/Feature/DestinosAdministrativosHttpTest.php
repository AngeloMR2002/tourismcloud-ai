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
use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Tests\TestCase;

/** HTTP, firma, validaciones y Eloquent reales; transporte SQL y caché simulados. */
#[AllowMockObjectsWithoutExpectations]
class DestinosAdministrativosHttpTest extends TestCase
{
    private string $secreto;

    private array $registros = [];

    private array $consumidas = [];

    private int $escrituras = 0;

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

        $conexion = $this->getMockBuilder(PostgresConnection::class)
            ->setConstructorArgs([static fn () => throw new LogicException('PDO prohibido.')])
            ->onlyMethods(['select', 'selectFromWriteConnection', 'update', 'transaction'])->getMock();
        // Sin PDO no hay transacción real: la escritura del destino se ejecuta directamente.
        $conexion->method('transaction')->willReturnCallback(static fn (\Closure $accion) => $accion($conexion));
        $conexion->method('select')->willReturnCallback(function ($sql, $bindings = []): array {
            self::assertStringContainsString('from "destinos"', $sql);
            if (str_contains($sql, 'count(*)')) {
                return [(object) ['aggregate' => count($this->registros)]];
            }
            if (str_contains($sql, 'where "destinos"."id" =')) {
                return isset($this->registros[$bindings[0]]) ? [(object) $this->registros[$bindings[0]]] : [];
            }
            $filas = array_values($this->registros);
            if (str_contains($sql, '"id" desc')) {
                usort($filas, static fn ($a, $b) => [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']]);
            }
            preg_match('/limit (\d+) offset (\d+)/', $sql, $pagina);

            return array_map(static fn ($fila) => (object) $fila, isset($pagina[1]) ? array_slice($filas, (int) $pagina[2], (int) $pagina[1]) : $filas);
        });
        $conexion->method('selectFromWriteConnection')->willReturnCallback(function ($sql, $bindings): array {
            self::assertSame(1, preg_match('/insert into "destinos" \((.+)\) values/', $sql, $columnas));
            $campos = array_map(static fn ($campo) => trim($campo, ' "'), explode(',', $columnas[1]));
            $id = count($this->registros) + 1;
            $this->registros[$id] = array_replace($this->registro($id), array_combine($campos, $bindings));
            $this->escrituras++;

            return [(object) ['id' => $id]];
        });
        $conexion->method('update')->willReturnCallback(function ($sql, $bindings): int {
            preg_match_all('/"(\w+)" = \?/', explode(' where ', $sql)[0], $campos);
            $id = array_pop($bindings);
            $this->registros[$id] = array_replace($this->registros[$id], array_combine($campos[1], $bindings));
            $this->escrituras++;

            return 1;
        });
        $this->app->make('db')->extend('pgsql', static fn () => $conexion);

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

    public function test_todas_las_operaciones_administrativas_exigen_firma(): void
    {
        foreach ([['GET', ''], ['GET', '/1'], ['POST', ''], ['PATCH', '/1'], ['PATCH', '/1/estado']] as [$metodo, $ruta]) {
            $this->json($metodo, '/api/admin/destinos'.$ruta)->assertUnauthorized();
        }
        self::assertSame(0, $this->escrituras);
    }

    public function test_creacion_y_detalle_sin_validacion_local_del_rol(): void
    {
        $this->enviar('POST', '', ['nombre' => 'Cusco', 'pais' => 'Perú', 'estado' => 'activo', 'operador_id' => 42])
            ->assertCreated()->assertJsonPath('data.nombre', 'Cusco')->assertJsonPath('data.operador_id', 42);
        $this->enviar('GET', '/1')->assertOk()->assertJsonPath('data.pais', 'Perú');
        self::assertSame(1, $this->escrituras);
    }

    public function test_actualizacion_parcial_desasigna_y_conserva_campos_omitidos(): void
    {
        $this->registros[1] = $this->registro(1);
        $this->enviar('PATCH', '/1', ['operador_id' => null, 'descripcion' => 'Nueva descripción'])
            ->assertOk()->assertJsonPath('data.operador_id', null)->assertJsonPath('data.nombre', 'Destino 1')
            ->assertJsonPath('data.descripcion', 'Nueva descripción');
        self::assertSame(7, $this->registros[1]['organizacion_id']);
    }

    public function test_estado_explicito_no_se_invierte_al_repetir_peticion(): void
    {
        $this->registros[1] = $this->registro(1);
        foreach (['inactivo', 'inactivo', 'activo'] as $estado) {
            $this->enviar('PATCH', '/1/estado', ['estado' => $estado, 'nombre' => 'Ignorado'])
                ->assertOk()->assertJsonPath('data.estado', $estado)->assertJsonPath('data.nombre', 'Destino 1');
        }
    }

    public function test_listado_administrativo_incluye_inactivos_y_pagina_de_diez(): void
    {
        for ($id = 1; $id <= 12; $id++) {
            $this->registros[$id] = $this->registro($id);
        }
        $this->enviar('GET', '')->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('data.0.id', 12)
            ->assertJsonPath('data.0.estado', 'inactivo')->assertJsonPath('meta.total', 12)
            ->assertJsonPath('meta.per_page', 10)->assertJsonStructure(['links' => ['next']]);
        $this->enviar('GET', '?page=2')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', 2);
        $this->enviar('GET', '?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
    }

    #[DataProvider('datosInvalidos')]
    public function test_rechaza_datos_invalidos_sin_escribir(array $datos, string $campo): void
    {
        $this->enviar('POST', '', array_replace(['nombre' => 'Cusco', 'pais' => 'Perú', 'estado' => 'activo'], $datos))
            ->assertUnprocessable()->assertJsonValidationErrors($campo);
        self::assertSame(0, $this->escrituras);
    }

    public static function datosInvalidos(): iterable
    {
        yield 'nombre requerido' => [['nombre' => null], 'nombre'];
        yield 'nombre largo' => [['nombre' => str_repeat('a', 151)], 'nombre'];
        yield 'pais requerido' => [['pais' => null], 'pais'];
        yield 'pais largo' => [['pais' => str_repeat('a', 101)], 'pais'];
        yield 'region larga' => [['region' => str_repeat('a', 101)], 'region'];
        yield 'ciudad larga' => [['ciudad' => str_repeat('a', 101)], 'ciudad'];
        yield 'descripcion invalida' => [['descripcion' => []], 'descripcion'];
        yield 'latitud inferior' => [['latitud' => -91], 'latitud'];
        yield 'latitud superior' => [['latitud' => 91], 'latitud'];
        yield 'longitud inferior' => [['longitud' => -181], 'longitud'];
        yield 'longitud superior' => [['longitud' => 181], 'longitud'];
        yield 'estado invalido' => [['estado' => 'borrado'], 'estado'];
        yield 'operador cero' => [['operador_id' => 0], 'operador_id'];
        yield 'operador fraccionario' => [['operador_id' => 1.5], 'operador_id'];
        yield 'organizacion no editable' => [['organizacion_id' => 8], 'organizacion_id'];
    }

    public function test_patch_no_permite_vaciar_campos_obligatorios_y_estado_es_obligatorio(): void
    {
        $this->registros[1] = $this->registro(1);
        $this->enviar('PATCH', '/1', ['nombre' => null, 'pais' => null, 'estado' => null])
            ->assertUnprocessable()->assertJsonValidationErrors(['nombre', 'pais', 'estado']);
        $this->enviar('PATCH', '/1/estado', [])->assertUnprocessable()->assertJsonValidationErrors('estado');
        self::assertSame(0, $this->escrituras);
    }

    public function test_destino_inexistente_devuelve_404(): void
    {
        $this->enviar('GET', '/999')->assertNotFound();
        $this->enviar('PATCH', '/999', ['nombre' => 'Nuevo'])->assertNotFound();
        $this->enviar('PATCH', '/999/estado', ['estado' => 'activo'])->assertNotFound();
        self::assertSame(0, $this->escrituras);
    }

    public function test_endpoints_publicos_conservan_estructura_y_acceso_sin_firma(): void
    {
        $this->registros[1] = $this->registro(1);
        $this->getJson('/api/catalogo/destinos')->assertOk()->assertJsonPath('data.current_page', 1)
            ->assertJsonPath('data.data.0.estado', 'inactivo');
        $this->getJson('/api/catalogo/destinos/1')->assertOk()->assertJsonPath('data.id', 1);
    }

    public function test_firma_no_puede_reutilizarse_ni_alterarse_el_cuerpo(): void
    {
        $token = $this->firmar('POST', '/api/admin/destinos', '{}');
        $this->call('POST', '/api/admin/destinos', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token], content: '{"nombre":"Alterado"}')
            ->assertUnauthorized();
        $this->call('POST', '/api/admin/destinos', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token], content: '{}')
            ->assertUnprocessable();
        $this->call('POST', '/api/admin/destinos', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token], content: '{}')
            ->assertUnauthorized();
        self::assertSame(0, $this->escrituras);
    }

    private function enviar(string $metodo, string $sufijo, array $datos = [])
    {
        $uri = '/api/admin/destinos'.$sufijo;
        $cuerpo = json_encode((object) $datos, JSON_THROW_ON_ERROR);

        return $this->call($metodo, $uri, server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->firmar($metodo, $uri, $cuerpo),
        ], content: $cuerpo);
    }

    private function firmar(string $metodo, string $uri, string $cuerpo): string
    {
        return JWT::encode([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo',
            'sub' => '42', 'rol' => 'administrador', 'estado' => 'activo', 'org' => '1',
            'iat' => time(), 'exp' => time() + 30, 'jti' => bin2hex(random_bytes(16)),
            'method' => $metodo, 'target' => $uri, 'content_type' => 'application/json', 'body_sha256' => hash('sha256', $cuerpo),
        ], $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);
    }

    private function registro(int $id): array
    {
        return [
            'id' => $id, 'organizacion_id' => 7, 'operador_id' => 42, 'nombre' => 'Destino '.$id,
            'descripcion' => null, 'pais' => 'Perú', 'region' => null, 'ciudad' => null,
            'latitud' => null, 'longitud' => null, 'estado' => 'inactivo',
            'created_at' => '2026-01-01 12:00:00', 'updated_at' => '2026-01-01 12:00:00',
        ];
    }
}
