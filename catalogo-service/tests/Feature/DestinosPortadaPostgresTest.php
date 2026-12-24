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
use Psr\Log\NullLogger;
use Tests\Concerns\EmpresaPredeterminadaPostgres;
use Tests\TestCase;

/** Portada de destinos: carga temporal, alta, reemplazo, retiro y publicación. PostgreSQL real en un esquema desechable. */
#[AllowMockObjectsWithoutExpectations]
class DestinosPortadaPostgresTest extends TestCase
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
        $config = getenv('DESTINOS_TEST_DB');
        if (! is_string($config) || $config === '') {
            $this->markTestSkipped('Define DESTINOS_TEST_DB con una conexión PostgreSQL de pruebas para ejecutar esta suite.');
        }
        $this->esquema = 'destinos_portada_test_'.bin2hex(random_bytes(8));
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
        foreach (['0001_01_01_000003_create_destinos_table.php', '2026_12_14_174222_add_organizacion_to_catalogo.php',
            '2026_12_20_200000_add_imagen_portada_to_destinos.php'] as $archivo) {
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
        if ($this->esquema !== null && preg_match('/\Adestinos_portada_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
            DB::statement('DROP SCHEMA IF EXISTS "'.$this->esquema.'" CASCADE');
            DB::purge('pgsql');
        }
        parent::tearDown();
    }

    public function test_crea_con_portada_la_reemplaza_y_la_quita(): void
    {
        $carga = $this->cargar();
        $respuesta = $this->enviar('POST', '', ['nombre' => 'Chimbote', 'pais' => 'Perú', 'estado' => 'activo', 'portada_carga' => $carga])
            ->assertCreated();
        $id = $respuesta->json('data.id');
        $primera = $respuesta->json('data.imagen_portada');
        self::assertMatchesRegularExpression('~\Adestinos/portadas/[0-9a-f-]{36}\.png\z~', $primera);
        self::assertStringEndsWith('/storage/'.$primera, $respuesta->json('data.portada_url'));
        Storage::disk('public')->assertExists($primera);

        // Una carga solo se usa una vez.
        $this->enviar('PATCH', "/{$id}", ['portada_carga' => $carga])->assertUnprocessable()->assertJsonValidationErrors('portada_carga');

        // Editar otros campos conserva la portada; una carga nueva la reemplaza y retira el archivo anterior.
        $this->enviar('PATCH', "/{$id}", ['descripcion' => 'Bahía'])->assertOk()->assertJsonPath('data.imagen_portada', $primera);
        $segunda = $this->enviar('PATCH', "/{$id}", ['portada_carga' => $this->cargar()])->assertOk()->json('data.imagen_portada');
        self::assertNotSame($primera, $segunda);
        Storage::disk('public')->assertMissing($primera);
        Storage::disk('public')->assertExists($segunda);

        // El catálogo público (portal de la empresa), la consulta interna y la ruta de la imagen exponen la portada.
        $url = Storage::disk('public')->url($segunda);
        $this->getJson('/api/catalogo/destinos?organizacion_id=1')->assertOk()->assertJsonPath('data.data.0.portada_url', $url);
        $this->consultar()->assertOk()->assertJsonPath('data.data.0.portada_url', $url);
        $this->get('/storage/'.$segunda)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->enviar('PATCH', "/{$id}", ['quitar_portada' => true])->assertOk()
            ->assertJsonPath('data.imagen_portada', null)->assertJsonPath('data.portada_url', null);
        Storage::disk('public')->assertMissing($segunda);
        $this->get('/storage/'.$segunda)->assertNotFound();
    }

    public function test_rechaza_cargas_ajenas_caducadas_o_invalidas(): void
    {
        $ajena = $this->cargar(usuario: '77');
        $this->enviar('POST', '', ['nombre' => 'Casma', 'pais' => 'Perú', 'estado' => 'activo', 'portada_carga' => $ajena])
            ->assertUnprocessable()->assertJsonValidationErrors('portada_carga');
        $caducada = $this->cargar();
        DB::table('destino_cargas')->where('id', $caducada)->update(['expira_at' => now()->subMinute()]);
        $this->enviar('POST', '', ['nombre' => 'Casma', 'pais' => 'Perú', 'estado' => 'activo', 'portada_carga' => $caducada])
            ->assertUnprocessable()->assertJsonValidationErrors('portada_carga');
        $this->enviar('POST', '', ['nombre' => 'Casma', 'pais' => 'Perú', 'estado' => 'activo', 'quitar_portada' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('quitar_portada');
        self::assertSame(0, DB::table('destinos')->count());
        self::assertSame([], Storage::disk('public')->allFiles());

        $this->enviar('POST', '/cargas/portada', 'contenido', 'image/avif')->assertStatus(415);
        $this->enviar('POST', '/cargas/portada', str_repeat('x', 5120 * 1024 + 1), 'image/png')->assertStatus(413);
        $this->enviar('POST', '/cargas/portada', 'contenido', 'image/png')->assertUnprocessable();

        // El mantenimiento borra las cargas caducadas o ya usadas.
        $this->artisan('destinos:limpiar-cargas')->expectsOutput('Cargas temporales eliminadas: 1')->assertSuccessful();
        self::assertSame(1, DB::table('destino_cargas')->count());
    }

    private function cargar(string $usuario = '42'): string
    {
        $foto = UploadedFile::fake()->image('foto.png');

        return $this->enviar('POST', '/cargas/portada', file_get_contents($foto->getPathname()), 'image/png', $usuario)
            ->assertCreated()->json('data.id');
    }

    private function enviar(string $metodo, string $sufijo, array|string $datos = [], string $tipo = 'application/json', string $usuario = '42')
    {
        $uri = '/api/admin/destinos'.$sufijo;
        $cuerpo = is_array($datos) ? json_encode((object) $datos, JSON_THROW_ON_ERROR) : $datos;

        return $this->call($metodo, $uri, server: ['CONTENT_TYPE' => $tipo, 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->firmar($metodo, $uri, $tipo, $cuerpo, $usuario, 'administrador')], content: $cuerpo);
    }

    private function consultar()
    {
        $uri = '/api/consulta-catalogo/destino';

        return $this->call('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->firmar('GET', $uri, '', '', '5', 'turista')]);
    }

    private function firmar(string $metodo, string $uri, string $tipo, string $cuerpo, string $usuario, string $rol): string
    {
        return JWT::encode([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo', 'sub' => $usuario,
            'rol' => $rol, 'estado' => 'activo', 'org' => '1', 'iat' => time(), 'exp' => time() + 30,
            'jti' => bin2hex(random_bytes(16)), 'method' => $metodo, 'target' => $uri,
            'content_type' => $tipo, 'body_sha256' => hash('sha256', $cuerpo),
        ], $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);
    }
}
