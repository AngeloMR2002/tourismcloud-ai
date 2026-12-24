<?php

namespace Tests\Feature;

use Firebase\JWT\JWT;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Tests\Concerns\EmpresaPredeterminadaPostgres;
use Tests\TestCase;

/** PostgreSQL real en un esquema desechable, archivos falsos y registro de JWT simulado. */
#[AllowMockObjectsWithoutExpectations]
class RutasConsultasPostgresTest extends TestCase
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
        $config = getenv('RUTAS_TEST_DB');
        if (! is_string($config) || $config === '') {
            $this->markTestSkipped('Define RUTAS_TEST_DB con una conexión PostgreSQL de pruebas para ejecutar esta suite.');
        }
        $this->esquema = 'rutas_test_'.bin2hex(random_bytes(8));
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
        DB::statement('CREATE TABLE actividades (id BIGSERIAL PRIMARY KEY)');
        foreach (['0001_01_01_000003_create_destinos_table.php', '0001_01_01_000005_create_atractivos_table.php',
            '0001_01_01_000013_create_rutas_table.php', '0001_01_01_000014_create_ruta_paradas_table.php',
            '2026_10_11_193015_add_imagen_portada_to_actividades_and_rutas.php', '2026_12_14_174222_add_organizacion_to_catalogo.php'] as $archivo) {
            (require database_path('migrations/'.$archivo))->up();
        }
        $this->asignarEmpresaPredeterminada();
        Storage::fake('local');
        Storage::fake('public');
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
        if ($this->esquema !== null && preg_match('/\Arutas_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
            DB::statement('DROP SCHEMA IF EXISTS "'.$this->esquema.'" CASCADE');
            DB::purge('pgsql');
        }
        parent::tearDown();
    }

    private function preparar(): void
    {
        DB::table('destinos')->insert([
            ['id' => 9, 'nombre' => 'Propio', 'pais' => 'Peru', 'operador_id' => 42, 'estado' => 'activo'],
            ['id' => 10, 'nombre' => 'Inactivo propio', 'pais' => 'Peru', 'operador_id' => 42, 'estado' => 'inactivo'],
            ['id' => 11, 'nombre' => 'Ajeno', 'pais' => 'Peru', 'operador_id' => 99, 'estado' => 'activo'],
        ]);
        DB::table('atractivos')->insert([
            ['id' => 3, 'destino_id' => 9, 'nombre' => 'Museo', 'costo_entrada' => '12.30', 'estado' => 'activo', 'imagen_portada' => 'atractivos/portadas/museo.png'],
            ['id' => 4, 'destino_id' => 9, 'nombre' => 'Plaza', 'costo_entrada' => '0.20', 'estado' => 'activo', 'imagen_portada' => null],
            ['id' => 5, 'destino_id' => 10, 'nombre' => 'Inactivo destino', 'costo_entrada' => '0', 'estado' => 'activo', 'imagen_portada' => null],
            ['id' => 6, 'destino_id' => 11, 'nombre' => 'Ajeno', 'costo_entrada' => '0', 'estado' => 'activo', 'imagen_portada' => null],
        ]);
        DB::table('rutas')->insert([
            'id' => 7, 'destino_id' => 9, 'nombre' => 'Ruta cultural', 'descripcion' => 'Historia regional',
            'distancia_km' => '2.50', 'duracion_estimada_min' => 120, 'estado' => 'activo',
        ]);
        DB::table('ruta_paradas')->insert([
            ['id' => 1, 'ruta_id' => 7, 'atractivo_id' => 4, 'orden' => 2],
            ['id' => 2, 'ruta_id' => 7, 'atractivo_id' => 3, 'orden' => 1],
        ]);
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

    public function test_catalogo_y_detalle_entregan_paradas_ordenadas_costos_y_portada_alternativa(): void
    {
        $this->preparar();
        $foto = UploadedFile::fake()->image('foto.png');
        Storage::disk('public')->put('atractivos/portadas/museo.png', file_get_contents($foto->getPathname()));
        $this->getJson('/api/catalogo/rutas')->assertOk()->assertJsonPath('data.per_page', 12)
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', '7')
            ->assertJsonPath('data.data.0.costo_entradas_referencial', '12.50');
        $this->getJson('/api/catalogo/rutas/7')->assertOk()->assertJsonPath('data.destino.id', '9')
            ->assertJsonPath('data.paradas_count', 2)->assertJsonPath('data.paradas.0.atractivo.id', '3')
            ->assertJsonPath('data.paradas.1.orden', 2)->assertJsonPath('data.duracion_estimada_min', 120)
            ->assertJsonPath('data.portada_url', Storage::disk('public')->url('atractivos/portadas/museo.png'))
            ->assertJsonMissingPath('data.destino.operador_id');
    }

    #[DataProvider('noPublicables')]
    public function test_reglas_de_visibilidad_retiraran_listado_y_detalle(string $caso): void
    {
        $this->preparar();
        match ($caso) {
            'ruta_inactiva' => DB::table('rutas')->where('id', 7)->update(['estado' => 'inactivo']),
            'destino_inactivo' => DB::table('destinos')->where('id', 9)->update(['estado' => 'inactivo']),
            'atractivo_inactivo' => DB::table('atractivos')->where('id', 3)->update(['estado' => 'inactivo']),
            'atractivo_eliminado' => DB::table('atractivos')->where('id', 3)->update(['deleted_at' => now()]),
            'otro_destino' => DB::table('atractivos')->where('id', 3)->update(['destino_id' => 11]),
            'insuficientes' => DB::table('ruta_paradas')->where('id', 1)->delete(),
            'repetidas' => DB::table('ruta_paradas')->insert(['ruta_id' => 7, 'atractivo_id' => 3, 'orden' => 3, 'id' => 3]),
        };
        $this->getJson('/api/catalogo/rutas')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson('/api/catalogo/rutas/7')->assertNotFound();
        $this->enviar('/api/operador/rutas/7')->assertOk()->assertJsonPath('data.id', '7');
    }

    public static function noPublicables(): iterable
    {
        foreach (['ruta_inactiva', 'destino_inactivo', 'atractivo_inactivo', 'atractivo_eliminado', 'otro_destino', 'insuficientes', 'repetidas'] as $caso) {
            yield $caso => [$caso];
        }
    }

    public function test_filtros_publicos_buscan_descripcion_y_aplican_limites_inclusivos(): void
    {
        $this->preparar();
        $this->getJson('/api/catalogo/rutas?destino_id=9&buscar=regional&duracion_min=120&duracion_max=120&costo_min=12.50&costo_max=12.50&distancia_max=2.50&por_pagina=9')
            ->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.per_page', 9);
        foreach (['buscar=inexistente', 'destino_id=11', 'duracion_min=121', 'duracion_max=119', 'costo_min=12.51', 'costo_max=12.49', 'distancia_max=2.49'] as $query) {
            $this->getJson('/api/catalogo/rutas?'.$query)->assertOk()->assertJsonPath('data.total', 0);
        }
    }

    public function test_listado_operador_restringe_propiedad_filtra_y_pagina(): void
    {
        $this->preparar();
        $this->enviar('/api/operador/rutas?destino_id=9&estado=activo&buscar=cultural&por_pagina=10')
            ->assertOk()->assertJsonPath('data.0.id', '7')->assertJsonPath('meta.per_page', 10)->assertJsonPath('meta.total', 1);
        $this->enviar('/api/operador/rutas')->assertOk()->assertJsonPath('meta.per_page', 15);
        $this->enviar('/api/operador/rutas?estado=inactivo')->assertOk()->assertJsonPath('meta.total', 0);
        $this->enviar('/api/operador/rutas', ['sub' => '99'])->assertOk()->assertJsonPath('meta.total', 0);
        $this->enviar('/api/operador/rutas/7', ['sub' => '99'])->assertForbidden();
        $this->enviar('/api/operador/rutas/7/opciones', ['sub' => '99'])->assertForbidden();
    }

    public function test_opciones_publicas_y_privadas_separan_destinos_y_atractivos_permitidos(): void
    {
        $this->preparar();
        $this->getJson('/api/catalogo/rutas/opciones')->assertOk()->assertJsonCount(2, 'data.destinos');
        $this->enviar('/api/operador/rutas/opciones?contexto=listado')->assertOk()->assertJsonCount(2, 'data.destinos')
            ->assertJsonPath('data.destinos.0.id', '10')->assertJsonMissingPath('data.atractivos_por_destino.11');
        $this->enviar('/api/operador/rutas/opciones')->assertOk()->assertJsonCount(1, 'data.destinos')
            ->assertJsonPath('data.destinos.0.id', '9')->assertJsonCount(2, 'data.atractivos_por_destino.9')
            ->assertJsonMissingPath('data.atractivos_por_destino.11');
        DB::table('rutas')->where('id', 7)->update(['destino_id' => 10]);
        $this->enviar('/api/operador/rutas/7/opciones')->assertOk()->assertJsonCount(2, 'data.destinos')
            ->assertJsonPath('data.destinos.0.id', '10')->assertJsonPath('data.atractivos_por_destino.10.0.id', '5');
        DB::table('atractivos')->where('id', 5)->update(['estado' => 'inactivo']);
        $this->enviar('/api/operador/rutas/7/opciones')->assertOk()->assertJsonCount(0, 'data.atractivos_por_destino.10');
    }

    public function test_firma_obligatoria_vinculada_a_uri_y_de_un_solo_uso(): void
    {
        $this->preparar();
        $this->getJson('/api/operador/rutas')->assertUnauthorized();
        $this->enviar('/api/operador/rutas', ['target' => '/api/operador/rutas/7'])->assertUnauthorized();
        $claims = ['jti' => bin2hex(random_bytes(16))];
        $this->enviar('/api/operador/rutas', $claims)->assertOk();
        $this->enviar('/api/operador/rutas', $claims)->assertUnauthorized();
        $this->enviar('/api/operador/rutas', ['rol' => 'turista', 'estado' => 'inactivo'])->assertOk();
    }

    #[DataProvider('invalidos')]
    public function test_filtros_invalidos_responden_422(string $query, string $campo): void
    {
        $this->getJson('/api/catalogo/rutas?'.$query)->assertUnprocessable()->assertJsonValidationErrors($campo);
    }

    public static function invalidos(): iterable
    {
        yield ['destino_id=9223372036854775808', 'destino_id'];
        yield ['destino_id=999', 'destino_id'];
        yield ['page=0', 'page'];
        yield ['por_pagina=10', 'por_pagina'];
        yield ['duracion_min=100&duracion_max=90', 'duracion_max'];
        yield ['costo_min=20&costo_max=10', 'costo_max'];
        yield ['distancia_max=-1', 'distancia_max'];
        yield ['buscar[]=x', 'buscar'];
        yield ['duracion_max=14401', 'duracion_max'];
    }

    public function test_portada_propia_prevalece_y_solo_se_sirven_imagenes_permitidas(): void
    {
        $this->preparar();
        $foto = UploadedFile::fake()->image('foto.png');
        $bytes = file_get_contents($foto->getPathname());
        Storage::disk('public')->put('atractivos/portadas/museo.png', $bytes);
        Storage::disk('public')->put('rutas/portadas/ruta.png', $bytes);
        DB::table('rutas')->where('id', 7)->update(['imagen_portada' => 'rutas/portadas/ruta.png']);
        $this->getJson('/api/catalogo/rutas/7')->assertOk()->assertJsonPath('data.portada_url', Storage::disk('public')->url('rutas/portadas/ruta.png'));
        $this->get('/storage/rutas/portadas/ruta.png')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/storage/rutas/portadas/inexistente.png')->assertNotFound();
        $this->get('/storage/rutas/cargas/privada.png')->assertForbidden();
    }

    public function test_id_fuera_de_bigint_y_recurso_inexistente_responden_404(): void
    {
        $this->getJson('/api/catalogo/rutas/9223372036854775808')->assertNotFound();
        $this->enviar('/api/operador/rutas/999')->assertNotFound();
    }
}
