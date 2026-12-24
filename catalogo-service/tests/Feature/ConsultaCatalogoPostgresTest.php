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
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Psr\Log\NullLogger;
use Tests\Concerns\EmpresaPredeterminadaPostgres;
use Tests\TestCase;

/** PostgreSQL real en un esquema desechable, archivos falsos y registro de JWT simulado. */
#[AllowMockObjectsWithoutExpectations]
class ConsultaCatalogoPostgresTest extends TestCase
{
    use EmpresaPredeterminadaPostgres;

    private ?string $esquema = null;

    private string $secreto;

    private array $consumidas = [];

    public function createApplication()
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->beforeBootstrapping(LoadEnvironmentVariables::class, static fn ($app) => $app->useEnvironmentPath(__DIR__.'/__sin_archivos_de_entorno__'));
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
        $this->esquema = 'consulta_catalogo_test_'.bin2hex(random_bytes(8));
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

        foreach (glob(database_path('migrations/0001_01_01_*.php')) as $archivo) {
            if (preg_match('/00000[3-9]_create_|00001[0134]_create_/', basename($archivo))) {
                (require $archivo)->up();
            }
        }
        (require database_path('migrations/2026_10_11_193015_add_imagen_portada_to_actividades_and_rutas.php'))->up();
        (require database_path('migrations/2026_10_24_000001_create_actividad_categoria_table.php'))->up();
        (require database_path('migrations/2026_10_12_000001_create_valoraciones_table.php'))->up();
        (require database_path('migrations/2026_12_14_174222_add_organizacion_to_catalogo.php'))->up();
        $this->asignarEmpresaPredeterminada();
        $conexion = $this->createStub(PostgresConnection::class);
        $conexion->method('getName')->willReturn('pgsql_afirmaciones');
        $conexion->method('getDriverName')->willReturn('pgsql');
        $conexion->method('getDatabaseName')->willReturn('tourism_catalogo');
        $conexion->method('getConfig')->willReturn([\PDO::ATTR_PERSISTENT => false]);
        $conexion->method('transactionLevel')->willReturn(0);
        $almacen = $this->createMock(DatabaseStore::class);
        $almacen->method('getConnection')->willReturn($conexion);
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

    protected function tearDown(): void
    {
        if ($this->esquema !== null && preg_match('/\Aconsulta_catalogo_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
            DB::statement('DROP SCHEMA IF EXISTS "'.$this->esquema.'" CASCADE');
            DB::purge('pgsql');
        }
        parent::tearDown();
    }

    private function preparar(): void
    {
        DB::table('destinos')->insert(['id' => 9, 'nombre' => 'Destino', 'pais' => 'Peru', 'estado' => 'activo']);
        DB::table('categorias_interes')->insert(['id' => 3, 'nombre' => 'Cultura']);
        DB::table('atractivos')->insert([
            ['id' => 31, 'destino_id' => 9, 'nombre' => 'Museo', 'estado' => 'inactivo', 'costo_entrada' => '10.00', 'deleted_at' => null],
            ['id' => 32, 'destino_id' => 9, 'nombre' => 'Plaza', 'estado' => 'activo', 'costo_entrada' => '2.50', 'deleted_at' => null],
            ['id' => 33, 'destino_id' => 9, 'nombre' => 'Eliminado', 'estado' => 'activo', 'costo_entrada' => '0', 'deleted_at' => now()],
        ]);
        DB::table('atractivo_categoria')->insert(['atractivo_id' => 31, 'categoria_id' => 3]);
        DB::table('horarios')->insert(['atractivo_id' => 31, 'dia' => 'lunes', 'hora_inicio' => '09:00', 'hora_fin' => '18:00']);
        DB::table('establecimientos')->insert(['id' => 41, 'destino_id' => 9, 'nombre' => 'Hotel', 'tipo' => 'hotel', 'estado' => 'activo']);
        DB::table('actividades')->insert(['id' => 51, 'destino_id' => 9, 'nombre' => 'Paseo', 'estado' => 'activo', 'costo' => '5.00']);
        DB::table('rutas')->insert(['id' => 61, 'destino_id' => 9, 'nombre' => 'Ruta', 'estado' => 'activo']);
        DB::table('ruta_paradas')->insert([['ruta_id' => 61, 'atractivo_id' => 31, 'orden' => 1], ['ruta_id' => 61, 'atractivo_id' => 32, 'orden' => 2]]);
    }

    private function enviar(string $tipo, string $query = '', array $claims = [])
    {
        $uri = '/api/consulta-catalogo/'.$tipo.$query;
        $token = JWT::encode(array_replace([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo', 'sub' => '42', 'rol' => 'turista', 'estado' => 'activo', 'org' => null,
            'iat' => time(), 'exp' => time() + 30, 'jti' => bin2hex(random_bytes(16)), 'method' => 'GET', 'target' => $uri, 'content_type' => '', 'body_sha256' => hash('sha256', ''),
        ], $claims), $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);

        return $this->call('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token]);
    }

    public function test_lectura_historica_entrega_relaciones_sin_incluir_eliminados(): void
    {
        $this->preparar();
        $this->enviar('atractivo', '?ids[]=31&ids[]=33')->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', '31')->assertJsonPath('data.data.0.estado', 'inactivo')
            ->assertJsonPath('data.data.0.horarios.lunes.abre', '09:00')->assertJsonPath('data.data.0.categorias.0.nombre', 'Cultura');
        foreach (['categoria', 'destino', 'actividad', 'establecimiento', 'ruta'] as $tipo) {
            $this->enviar($tipo)->assertOk()->assertJsonCount(1, 'data.data');
        }
    }

    public function test_visibilidad_y_filtros_se_resuelven_en_el_servicio(): void
    {
        $this->preparar();
        $this->enviar('atractivo', '?activos=1')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', '32');
        $this->enviar('atractivo', '?destino_id=999')->assertOk()->assertJsonCount(0, 'data.data');
        $this->enviar('ruta', '?visibles=1')->assertOk()->assertJsonCount(0, 'data.data');
        DB::table('atractivos')->where('id', 31)->update(['estado' => 'activo']);
        $this->enviar('ruta', '?visibles=1')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.costo_entradas_referencial', '12.50');
    }

    public function test_sin_firma_o_con_otra_uri_no_se_permite_la_consulta(): void
    {
        $this->getJson('/api/consulta-catalogo/atractivo')->assertUnauthorized();
        $this->enviar('atractivo', claims: ['target' => '/api/consulta-catalogo/destino'])->assertUnauthorized();
        $this->enviar('categoria', '?ids[]=0')->assertUnprocessable();
        $this->enviar('categoria', '?'.http_build_query(['ids' => range(1, 101)]))->assertUnprocessable();
    }
}
