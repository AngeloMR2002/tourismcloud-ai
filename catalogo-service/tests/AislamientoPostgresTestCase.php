<?php

namespace Tests;

use Firebase\JWT\JWT;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Psr\Log\NullLogger;

/**
 * Base de las pruebas de aislamiento en PostgreSQL real: un esquema temporal con dos empresas que comparten el
 * catálogo. Todo lo de la empresa 2 menciona «Huaraz» (MARCA_EMPRESA_B) para detectar fugas en cualquier respuesta.
 * El operador 42 y el proveedor 43 existen en ambas a propósito: el aislamiento depende de la empresa, no solo
 * del propietario.
 *
 * Identificadores fijos — empresa 1: destino 1, atractivos 11 y 12, ruta 13, establecimiento 14, actividad 15,
 * valoración 1, imagen 1. Empresa 2: destino 2, atractivos 21 y 22, ruta 23, establecimiento 24, actividad 25,
 * valoración 2, imagen 2.
 */
abstract class AislamientoPostgresTestCase extends TestCase
{
    protected const string MARCA_EMPRESA_B = 'Huaraz';

    protected ?string $esquema = null;

    protected string $secreto;

    private array $consumidas = [];

    public function createApplication()
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->beforeBootstrapping(LoadEnvironmentVariables::class, static fn ($app) => $app->useEnvironmentPath(__DIR__.'/Feature/__sin_archivos_de_entorno__'));
        $app->instance('log', new NullLogger);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $config = getenv('CONSULTA_CATALOGO_TEST_DB');
        if (! is_string($config) || $config === '') {
            $this->markTestSkipped('Define CONSULTA_CATALOGO_TEST_DB con una conexión PostgreSQL de pruebas para ejecutar esta suite.');
        }
        $this->esquema = 'aislamiento_test_'.bin2hex(random_bytes(8));
        $this->secreto = bin2hex(random_bytes(48));
        config()->set([
            'app.debug' => false, 'database.default' => 'pgsql',
            'database.connections.pgsql' => array_replace(json_decode($config, true, 32, JSON_THROW_ON_ERROR), ['driver' => 'pgsql', 'search_path' => $this->esquema]),
            'identidad_firmada.secreto' => $this->secreto,
            'cache.stores.afirmaciones' => ['driver' => 'database', 'connection' => 'pgsql_afirmaciones', 'table' => 'identidad_afirmaciones_cache'],
        ]);
        DB::purge('pgsql');
        DB::statement('CREATE SCHEMA "'.$this->esquema.'"');
        DB::statement('SET search_path TO "'.$this->esquema.'"');

        $migraciones = glob(database_path('migrations/*.php'));
        sort($migraciones);
        foreach ($migraciones as $archivo) {
            (require $archivo)->up();
        }
        $this->simularRegistroDeAfirmaciones();
        $this->preparar();
    }

    protected function tearDown(): void
    {
        if ($this->esquema !== null && preg_match('/\Aaislamiento_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
            DB::statement('DROP SCHEMA IF EXISTS "'.$this->esquema.'" CASCADE');
            DB::purge('pgsql');
        }
        parent::tearDown();
    }

    protected function preparar(): void
    {
        DB::table('categorias_interes')->insert(['id' => 1, 'nombre' => 'Cultura']);
        foreach ([1 => ['Chimbote', 'Malecón', 'Plaza'], 2 => ['Huaraz', 'Laguna de Huaraz', 'Mirador de Huaraz']] as $empresa => [$destino, $primero, $segundo]) {
            DB::table('destinos')->insert(['id' => $empresa, 'organizacion_id' => $empresa, 'operador_id' => 42, 'nombre' => $destino, 'pais' => 'Perú']);
            DB::table('atractivos')->insert([
                ['id' => $empresa * 10 + 1, 'organizacion_id' => $empresa, 'destino_id' => $empresa, 'nombre' => $primero],
                ['id' => $empresa * 10 + 2, 'organizacion_id' => $empresa, 'destino_id' => $empresa, 'nombre' => $segundo],
            ]);
            DB::table('rutas')->insert(['id' => $empresa * 10 + 3, 'organizacion_id' => $empresa, 'destino_id' => $empresa, 'nombre' => 'Ruta '.$destino]);
            DB::table('ruta_paradas')->insert([
                ['ruta_id' => $empresa * 10 + 3, 'atractivo_id' => $empresa * 10 + 1, 'orden' => 1],
                ['ruta_id' => $empresa * 10 + 3, 'atractivo_id' => $empresa * 10 + 2, 'orden' => 2],
            ]);
            DB::table('establecimientos')->insert(['id' => $empresa * 10 + 4, 'organizacion_id' => $empresa, 'destino_id' => $empresa, 'proveedor_id' => 43, 'tipo' => 'hotel', 'nombre' => 'Hotel '.$destino]);
            DB::table('actividades')->insert(['id' => $empresa * 10 + 5, 'organizacion_id' => $empresa, 'destino_id' => $empresa, 'nombre' => 'Tour '.$destino]);
            DB::table('valoraciones')->insert(['id' => $empresa, 'usuario_id' => 100 + $empresa, 'valorable_type' => 'atractivo', 'valorable_id' => $empresa * 10 + 1, 'puntuacion' => 5]);
        }
        // Hijos de un recurso de cada empresa: imágenes y horarios.
        DB::table('imagenes')->insert([
            ['id' => 1, 'entidad_tipo' => 'atractivo', 'entidad_id' => 11, 'url' => '/storage/atractivos/galeria/a.png', 'orden' => 0],
            ['id' => 2, 'entidad_tipo' => 'atractivo', 'entidad_id' => 21, 'url' => '/storage/atractivos/galeria/huaraz.png', 'orden' => 0],
        ]);
        DB::table('horarios')->insert([
            ['atractivo_id' => 11, 'dia' => 'lunes', 'hora_inicio' => '09:00', 'hora_fin' => '17:00'],
            ['atractivo_id' => 21, 'dia' => 'lunes', 'hora_inicio' => '09:00', 'hora_fin' => '17:00'],
        ]);
        foreach (['destinos', 'atractivos', 'rutas', 'establecimientos', 'actividades', 'valoraciones', 'imagenes', 'horarios'] as $tabla) {
            DB::statement("SELECT setval(pg_get_serial_sequence('{$tabla}', 'id'), 100)");
        }
    }

    /** Identidad firmada por defecto: operador 42 de la empresa 1. */
    protected function enviar(string $metodo, string $uri, ?array $datos = null, array $claims = []): TestResponse
    {
        $cuerpo = $datos === null ? '' : json_encode($datos, JSON_THROW_ON_ERROR);
        // Como el backend: las lecturas van sin tipo de contenido y las escrituras, como JSON.
        $tipo = $metodo === 'GET' ? '' : 'application/json';
        $token = JWT::encode(array_replace([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo', 'sub' => '42',
            'rol' => 'operador_turistico', 'estado' => 'activo', 'org' => '1',
            'iat' => time(), 'exp' => time() + 30, 'jti' => bin2hex(random_bytes(16)),
            'method' => $metodo, 'target' => $uri, 'content_type' => $tipo, 'body_sha256' => hash('sha256', $cuerpo),
        ], $claims), $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);
        $servidor = ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token];
        if ($tipo !== '') {
            $servidor['CONTENT_TYPE'] = $tipo;
        }

        return $this->call($metodo, $uri, server: $servidor, content: $cuerpo);
    }

    private function simularRegistroDeAfirmaciones(): void
    {
        $conexion = $this->createStub(PostgresConnection::class);
        $conexion->method('getName')->willReturn('pgsql_afirmaciones');
        $conexion->method('getDriverName')->willReturn('pgsql');
        $conexion->method('getDatabaseName')->willReturn('tourism_catalogo');
        $conexion->method('getConfig')->willReturn([\PDO::ATTR_PERSISTENT => false]);
        $conexion->method('transactionLevel')->willReturn(0);
        $almacen = $this->createStub(DatabaseStore::class);
        $almacen->method('getConnection')->willReturn($conexion);
        $almacen->method('add')->willReturnCallback(function ($clave): bool {
            if (isset($this->consumidas[$clave])) {
                return false;
            }
            $this->consumidas[$clave] = true;

            return true;
        });
        $cache = $this->createStub(CacheManager::class);
        $cache->method('store')->willReturn(new Repository($almacen));
        Cache::swap($cache);
    }
}
