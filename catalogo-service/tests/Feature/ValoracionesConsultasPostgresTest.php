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
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Tests\Concerns\EmpresaPredeterminadaPostgres;
use Tests\TestCase;

/** PostgreSQL real en un esquema desechable, archivos falsos y registro de JWT simulado. */
#[AllowMockObjectsWithoutExpectations]
class ValoracionesConsultasPostgresTest extends TestCase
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
        $config = getenv('VALORACIONES_TEST_DB');
        if (! is_string($config) || $config === '') {
            $this->markTestSkipped('Define VALORACIONES_TEST_DB con una conexión PostgreSQL de pruebas para ejecutar esta suite.');
        }
        $this->esquema = 'valoraciones_test_'.bin2hex(random_bytes(8));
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

        foreach (['0001_01_01_000003_create_destinos_table.php', '0001_01_01_000005_create_atractivos_table.php',
            '0001_01_01_000007_create_establecimientos_table.php', '2026_10_12_000001_create_valoraciones_table.php', '2026_12_14_174222_add_organizacion_to_catalogo.php'] as $archivo) {
            (require database_path('migrations/'.$archivo))->up();
        }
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
        if ($this->esquema !== null && preg_match('/\Avaloraciones_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
            DB::statement('DROP SCHEMA IF EXISTS "'.$this->esquema.'" CASCADE');
            DB::purge('pgsql');
        }
        parent::tearDown();
    }

    private function preparar(): void
    {
        DB::table('destinos')->insert(['id' => 9, 'nombre' => 'Destino', 'pais' => 'Peru', 'estado' => 'inactivo']);
        DB::table('atractivos')->insert([
            ['id' => 3, 'destino_id' => 9, 'nombre' => 'Museo', 'estado' => 'inactivo', 'deleted_at' => null],
            ['id' => 4, 'destino_id' => 9, 'nombre' => 'Sin resenas', 'estado' => 'activo', 'deleted_at' => null],
            ['id' => 5, 'destino_id' => 9, 'nombre' => 'Eliminado', 'estado' => 'activo', 'deleted_at' => now()],
        ]);
        DB::table('establecimientos')->insert(['id' => 3, 'destino_id' => 9, 'nombre' => 'Hotel', 'tipo' => 'hotel', 'estado' => 'inactivo']);
        foreach ([[1, 42, 'atractivo', 3, 5], [2, 43, 'atractivo', 3, 5], [3, 44, 'atractivo', 3, 2], [4, 42, 'establecimiento', 3, 1], [5, 42, 'atractivo', 5, 4]] as [$id, $usuario, $tipo, $recurso, $puntuacion]) {
            DB::table('valoraciones')->insert(['id' => $id, 'usuario_id' => $usuario, 'valorable_type' => $tipo, 'valorable_id' => $recurso,
                'puntuacion' => $puntuacion, 'comentario' => $id === 1 ? 'Excelente' : null, 'visita_verificada' => $id === 1,
                'created_at' => '2026-11-01 12:00:00', 'updated_at' => '2026-11-02 12:00:00']);
        }
    }

    private function enviar(string $tipo = 'atractivo', string $id = '3', array $claims = [])
    {
        $uri = '/api/usuario/valoraciones/'.$tipo.'/'.$id.'/mia';
        $token = JWT::encode(array_replace([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo', 'sub' => '42',
            'rol' => 'turista', 'estado' => 'activo', 'org' => null, 'iat' => time(), 'exp' => time() + 30,
            'jti' => bin2hex(random_bytes(16)), 'method' => 'GET', 'target' => $uri, 'content_type' => '', 'body_sha256' => hash('sha256', ''),
        ], $claims), $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);

        return $this->call('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token]);
    }

    public function test_detalle_publico_preserva_orden_estadisticas_y_campos_explicitos(): void
    {
        $this->preparar();
        $respuesta = $this->getJson('/api/catalogo/valoraciones/atractivo/3')->assertOk()
            ->assertJsonPath('data.valorable_type', 'atractivo')->assertJsonPath('data.valorable_id', '3')
            ->assertJsonPath('data.total_resenas', 3)->assertJsonPath('data.promedio_puntuacion', 4)
            ->assertJsonPath('data.distribucion_estrellas.5.cantidad', 2)->assertJsonPath('data.distribucion_estrellas.5.porcentaje', 66.7)
            ->assertJsonPath('data.distribucion_estrellas.2.porcentaje', 33.3)->assertJsonPath('data.distribucion_estrellas.1.cantidad', 0)
            ->assertJsonPath('data.valoraciones.0.id', '3')->assertJsonPath('data.valoraciones.1.id', '2')
            ->assertJsonPath('data.valoraciones.2.usuario_id', '42')->assertJsonPath('data.valoraciones.2.visita_verificada', true)
            ->assertJsonPath('data.valoraciones.2.comentario', 'Excelente')->assertJsonMissingPath('data.mi_valoracion');
        self::assertSame(['id', 'usuario_id', 'valorable_type', 'valorable_id', 'puntuacion', 'comentario', 'visita_verificada', 'created_at', 'updated_at'], array_keys($respuesta->json('data.valoraciones.0')));
        DB::table('valoraciones')->where('id', 1)->update(['created_at' => '2026-11-03 12:00:00']);
        $this->getJson('/api/catalogo/valoraciones/atractivo/3')->assertOk()->assertJsonPath('data.valoraciones.0.id', '1');
    }

    public function test_tipos_se_aislan_incluso_con_el_mismo_identificador(): void
    {
        $this->preparar();
        $this->getJson('/api/catalogo/valoraciones/establecimiento/3')->assertOk()->assertJsonPath('data.total_resenas', 1)
            ->assertJsonPath('data.promedio_puntuacion', 1)->assertJsonPath('data.valoraciones.0.id', '4');
        $this->enviar('establecimiento')->assertOk()->assertJsonPath('data.id', '4');
    }

    public function test_sin_resenas_devuelve_ceros_y_cinco_estrellas(): void
    {
        $this->preparar();
        $respuesta = $this->getJson('/api/catalogo/valoraciones/atractivo/4')->assertOk()->assertJsonPath('data.valoraciones', [])
            ->assertJsonPath('data.total_resenas', 0)->assertJsonPath('data.promedio_puntuacion', 0)->assertJsonCount(5, 'data.distribucion_estrellas');
        foreach ([5, 4, 3, 2, 1] as $estrella) {
            self::assertSame(0, $respuesta->json('data.distribucion_estrellas.'.$estrella.'.cantidad'));
        }
    }

    public function test_resumenes_agrupados_omiten_eliminados_e_inexistentes_y_preservan_ceros(): void
    {
        $this->preparar();
        $this->getJson('/api/catalogo/valoraciones/resumenes?tipo=atractivo&ids[]=4&ids[]=999&ids[]=5&ids[]=3')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.valorable_id', '4')->assertJsonPath('data.0.total_resenas', 0)
            ->assertJsonPath('data.1.valorable_id', '3')->assertJsonPath('data.1.promedio_puntuacion', 4)->assertJsonMissingPath('data.1.valoraciones');
        $this->getJson('/api/catalogo/valoraciones/resumenes?tipo=establecimiento&ids[]=3')->assertOk()->assertJsonPath('data.0.promedio_puntuacion', 1);
        $this->getJson('/api/catalogo/valoraciones/resumenes?tipo=atractivo&ids[]=999')->assertOk()->assertJsonPath('data', []);
    }

    public function test_valoracion_propia_depende_de_la_identidad_firmada(): void
    {
        $this->preparar();
        $this->enviar()->assertOk()->assertJsonPath('data.id', '1')->assertJsonPath('data.usuario_id', '42');
        $this->enviar(claims: ['sub' => '43'])->assertOk()->assertJsonPath('data.id', '2');
        $this->enviar(claims: ['sub' => '99'])->assertOk()->assertJsonPath('data', null);
        $this->enviar(id: '4')->assertOk()->assertJsonPath('data', null);
        $this->enviar(claims: ['rol' => 'proveedor', 'estado' => 'inactivo'])->assertOk()->assertJsonPath('data.id', '1');
    }

    public function test_promedios_redondeados_y_limite_de_cien_recursos_en_consulta_agrupada(): void
    {
        $this->preparar();
        DB::table('valoraciones')->insert(['id' => 6, 'usuario_id' => 45, 'valorable_type' => 'atractivo', 'valorable_id' => 3,
            'puntuacion' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson('/api/catalogo/valoraciones/atractivo/3')->assertOk()->assertJsonPath('data.promedio_puntuacion', 3.8);
        $this->getJson('/api/catalogo/valoraciones/resumenes?tipo=atractivo&'.http_build_query(['ids' => range(1, 100)]))
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.valorable_id', '3')
            ->assertJsonPath('data.0.promedio_puntuacion', 3.8)->assertJsonPath('data.0.distribucion_estrellas.5.porcentaje', 50);
    }

    public function test_firma_es_obligatoria_y_no_admite_reutilizacion_ni_otra_uri(): void
    {
        $this->preparar();
        $this->getJson('/api/usuario/valoraciones/atractivo/3/mia?usuario_id=42')->assertUnauthorized();
        $claims = ['jti' => bin2hex(random_bytes(16))];
        $this->enviar(claims: $claims)->assertOk();
        $this->enviar(claims: $claims)->assertUnauthorized();
        $this->enviar(claims: ['target' => '/api/usuario/valoraciones/atractivo/4/mia'])->assertUnauthorized();
    }

    #[DataProvider('recursosInvalidos')]
    public function test_recursos_invalidos_responden_404(string $tipo, string $id): void
    {
        $this->preparar();
        $this->getJson('/api/catalogo/valoraciones/'.$tipo.'/'.$id)->assertNotFound();
        $this->enviar($tipo, $id)->assertNotFound();
    }

    public static function recursosInvalidos(): iterable
    {
        yield ['ruta', '3'];
        yield ['atractivo', '999'];
        yield ['atractivo', '5'];
        yield ['atractivo', '0'];
        yield ['establecimiento', '9223372036854775808'];
    }

    #[DataProvider('filtrosInvalidos')]
    public function test_resumenes_validan_tipo_e_identificadores(string $query, string $campo): void
    {
        $this->getJson('/api/catalogo/valoraciones/resumenes?'.$query)->assertUnprocessable()->assertJsonValidationErrors($campo);
    }

    public static function filtrosInvalidos(): iterable
    {
        yield ['ids[]=3', 'tipo'];
        yield ['tipo=ruta&ids[]=3', 'tipo'];
        yield ['tipo=atractivo', 'ids'];
        yield ['tipo=atractivo&ids=3', 'ids'];
        yield ['tipo=atractivo&ids[a]=3', 'ids'];
        yield ['tipo=atractivo&ids[]=0', 'ids.0'];
        yield ['tipo=atractivo&ids[]=9223372036854775808', 'ids.0'];
        yield ['tipo=atractivo&ids[]=3&ids[]=3', 'ids.0'];
        yield ['tipo=atractivo&'.http_build_query(['ids' => range(1, 101)]), 'ids'];
    }
}
