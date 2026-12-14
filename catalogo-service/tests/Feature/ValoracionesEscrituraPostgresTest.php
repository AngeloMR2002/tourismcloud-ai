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
use Symfony\Component\Process\Process;
use Tests\Concerns\EmpresaPredeterminadaPostgres;
use Tests\TestCase;

/** PostgreSQL real en un esquema desechable, archivos falsos y registro de JWT simulado. */
#[AllowMockObjectsWithoutExpectations]
class ValoracionesEscrituraPostgresTest extends TestCase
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
        $this->esquema = 'valoraciones_escritura_test_'.bin2hex(random_bytes(8));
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
        if ($this->esquema !== null && preg_match('/\Avaloraciones_escritura_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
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
        DB::statement("SELECT setval(pg_get_serial_sequence('valoraciones', 'id'), 5)");
    }

    private function enviar(string $metodo, string $uri, array|string|null $datos = null, array $claims = [], string $contenido = 'application/json')
    {
        $cuerpo = is_array($datos) ? json_encode((object) $datos, JSON_THROW_ON_ERROR) : ($datos ?? '');
        $token = JWT::encode(array_replace([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo', 'sub' => '42',
            'rol' => 'turista', 'estado' => 'activo', 'org' => null, 'iat' => time(), 'exp' => time() + 30,
            'jti' => bin2hex(random_bytes(16)), 'method' => $metodo, 'target' => $uri,
            'content_type' => $contenido, 'body_sha256' => hash('sha256', $cuerpo),
        ], $claims), $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);

        return $this->call($metodo, $uri, server: ['CONTENT_TYPE' => $contenido, 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token], content: $cuerpo);
    }

    public function test_crear_actualizar_y_repetir_conserva_una_sola_valoracion_y_fecha_original(): void
    {
        $this->preparar();
        $uri = '/api/usuario/valoraciones/atractivo/4';
        $creada = $this->enviar('PUT', $uri, ['puntuacion' => 4, 'comentario' => '  Muy bien  '])->assertCreated()
            ->assertJsonPath('data.usuario_id', '42')->assertJsonPath('data.comentario', 'Muy bien')->assertJsonPath('data.visita_verificada', false)->json('data');
        foreach ([1, 2] as $intento) {
            $this->enviar('PUT', $uri, ['puntuacion' => 2])->assertOk()->assertJsonPath('data.id', $creada['id'])
                ->assertJsonPath('data.comentario', null)->assertJsonPath('data.created_at', $creada['created_at']);
        }
        self::assertSame(1, DB::table('valoraciones')->where('usuario_id', 42)->where('valorable_type', 'atractivo')->where('valorable_id', 4)->count());
    }

    public function test_actualizacion_preserva_visita_verificada_y_normaliza_comentarios_vacios(): void
    {
        $this->preparar();
        foreach (['   ', null] as $comentario) {
            $this->enviar('PUT', '/api/usuario/valoraciones/atractivo/3', ['puntuacion' => 3, 'comentario' => $comentario])->assertOk()
                ->assertJsonPath('data.id', '1')->assertJsonPath('data.comentario', null)->assertJsonPath('data.visita_verificada', true);
        }
        $this->enviar('PUT', '/api/usuario/valoraciones/establecimiento/3', ['puntuacion' => 5])->assertOk()->assertJsonPath('data.id', '4');
        self::assertSame(3, DB::table('valoraciones')->where('id', 1)->value('puntuacion'));
    }

    public function test_cualquier_identidad_verificada_puede_valorar_sin_revalidar_roles(): void
    {
        $this->preparar();
        foreach (['administrador', 'operador_turistico', 'proveedor', 'turista'] as $rol) {
            $this->enviar('PUT', '/api/usuario/valoraciones/atractivo/4', ['puntuacion' => 5], ['rol' => $rol])->assertSuccessful();
        }
        self::assertSame(1, DB::table('valoraciones')->where('valorable_id', 4)->count());
    }

    #[DataProvider('datosInvalidos')]
    public function test_validacion_rechaza_campos_invalidos_y_campos_de_control(array $datos): void
    {
        $this->preparar();
        $this->enviar('PUT', '/api/usuario/valoraciones/atractivo/4', $datos)->assertUnprocessable();
        self::assertSame(5, DB::table('valoraciones')->count());
    }

    public static function datosInvalidos(): iterable
    {
        yield [[]];
        yield [['puntuacion' => 0]];
        yield [['puntuacion' => 6]];
        yield [['puntuacion' => 'x']];
        yield [['puntuacion' => 5, 'comentario' => str_repeat('a', 1001)]];
        yield [['puntuacion' => 5, 'usuario_id' => 99]];
        yield [['puntuacion' => 5, 'visita_verificada' => true]];
        yield [['puntuacion' => 5, 'created_at' => '2026-01-01']];
        yield [['puntuacion' => 5, 'accion' => 'valoraciones.eliminar_terceros']];
        yield [['puntuacion' => 5, 'comentario' => ['invalido']]];
    }

    #[DataProvider('recursosInvalidos')]
    public function test_no_se_valoran_recursos_inexistentes_eliminados_o_tipos_no_admitidos(string $tipo, string $id): void
    {
        $this->preparar();
        $this->enviar('PUT', '/api/usuario/valoraciones/'.$tipo.'/'.$id, ['puntuacion' => 5])->assertNotFound();
    }

    public static function recursosInvalidos(): iterable
    {
        yield ['ruta', '3'];
        yield ['atractivo', '999'];
        yield ['atractivo', '5'];
        yield ['atractivo', '0'];
        yield ['establecimiento', '9223372036854775808'];
    }

    public function test_autor_puede_eliminar_incluso_si_el_recurso_esta_eliminado(): void
    {
        $this->preparar();
        $this->enviar('DELETE', '/api/usuario/valoraciones/5')->assertNoContent();
        self::assertFalse(DB::table('valoraciones')->where('id', 5)->exists());
        $this->enviar('DELETE', '/api/usuario/valoraciones/5')->assertNotFound();
        $this->enviar('DELETE', '/api/usuario/valoraciones/2')->assertForbidden();
        $this->enviar('DELETE', '/api/usuario/valoraciones/2', claims: ['rol' => 'administrador'])->assertForbidden();
        self::assertTrue(DB::table('valoraciones')->where('id', 2)->exists());
    }

    public function test_moderacion_exige_autorizacion_firmada_y_no_un_rol_o_campo_del_cuerpo(): void
    {
        $this->preparar();
        $uri = '/api/moderacion/valoraciones/2';
        $this->enviar('DELETE', $uri, claims: ['rol' => 'administrador'])->assertForbidden();
        $this->enviar('DELETE', $uri, ['accion' => 'valoraciones.eliminar_terceros'], ['rol' => 'administrador'])->assertForbidden();
        // Con la acción firmada, un rol que no administra tampoco modera.
        $this->enviar('DELETE', $uri, claims: ['accion' => 'valoraciones.eliminar_terceros'])->assertForbidden();
        $this->enviar('DELETE', $uri, claims: ['rol' => 'administrador_plataforma', 'accion' => 'valoraciones.eliminar_terceros'])->assertNoContent();
        self::assertFalse(DB::table('valoraciones')->where('id', 2)->exists());
    }

    public function test_autorizacion_de_moderacion_no_se_acepta_en_otras_operaciones_o_con_otro_valor(): void
    {
        $this->preparar();
        $this->enviar('PUT', '/api/usuario/valoraciones/atractivo/4', ['puntuacion' => 5], ['accion' => 'valoraciones.eliminar_terceros'])->assertUnauthorized();
        $this->enviar('DELETE', '/api/usuario/valoraciones/2', claims: ['accion' => 'valoraciones.eliminar_terceros'])->assertUnauthorized();
        $this->enviar('DELETE', '/api/moderacion/valoraciones/2', claims: ['accion' => 'otra'])->assertUnauthorized();
        $this->enviar('DELETE', '/api/moderacion/valoraciones/2', claims: ['accion' => null])->assertUnauthorized();
        self::assertTrue(DB::table('valoraciones')->where('id', 2)->exists());
    }

    public function test_firma_se_vincula_a_metodo_uri_y_cuerpo_y_no_se_reutiliza(): void
    {
        $this->preparar();
        $uri = '/api/usuario/valoraciones/atractivo/4';
        $this->putJson($uri, ['puntuacion' => 5])->assertUnauthorized();
        $this->enviar('PUT', $uri, ['puntuacion' => 5], ['body_sha256' => hash('sha256', '')])->assertUnauthorized();
        $this->enviar('PUT', $uri, ['puntuacion' => 5], ['method' => 'POST'])->assertUnauthorized();
        $this->enviar('DELETE', '/api/moderacion/valoraciones/2', claims: ['accion' => 'valoraciones.eliminar_terceros', 'target' => '/api/moderacion/valoraciones/3'])->assertUnauthorized();
        $claims = ['jti' => bin2hex(random_bytes(16))];
        $this->enviar('PUT', $uri, ['puntuacion' => 5], $claims)->assertCreated();
        $this->enviar('PUT', $uri, ['puntuacion' => 5], $claims)->assertUnauthorized();
    }

    public function test_json_y_tipo_de_contenido_se_validan_antes_de_escribir(): void
    {
        $this->preparar();
        $uri = '/api/usuario/valoraciones/atractivo/4';
        $this->enviar('PUT', $uri, '{"puntuacion":5,"puntuacion":1}')->assertStatus(400);
        $this->enviar('PUT', $uri, '[]')->assertStatus(400);
        $this->enviar('PUT', $uri, '{"puntuacion":4.5}')->assertUnprocessable();
        $this->enviar('PUT', $uri, ['puntuacion' => 5], contenido: 'text/plain')->assertStatus(415);
        self::assertSame(5, DB::table('valoraciones')->count());
    }

    public function test_fallo_de_guardado_revierte_actualizacion(): void
    {
        $this->preparar();
        DB::unprepared("CREATE FUNCTION fallar_valoracion() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RAISE EXCEPTION ''fallo simulado''; END'; CREATE TRIGGER fallo BEFORE UPDATE ON valoraciones FOR EACH ROW EXECUTE FUNCTION fallar_valoracion()");
        $this->enviar('PUT', '/api/usuario/valoraciones/atractivo/3', ['puntuacion' => 1, 'comentario' => 'No guardar'])->assertStatus(500);
        self::assertSame(5, DB::table('valoraciones')->where('id', 1)->value('puntuacion'));
        self::assertSame('Excelente', DB::table('valoraciones')->where('id', 1)->value('comentario'));
    }

    public function test_dos_procesos_concurrentes_crean_una_sola_valoracion(): void
    {
        $this->preparar();
        $codigo = <<<'PHP'
require 'vendor/autoload.php';
$config = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$app = require 'bootstrap/app.php';
$app->useEnvironmentPath(getcwd().'/__sin_archivos_de_entorno__');
$app->instance('log', new Psr\Log\NullLogger);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config()->set(['database.default' => 'pgsql', 'database.connections.pgsql' => $config]);
Illuminate\Support\Facades\DB::purge('pgsql');
echo "ready\n";
flush();
$valoracion = app(App\Modules\Valoraciones\Services\EscrituraValoraciones::class)->guardar(
    new App\Auth\IdentidadVerificada('42', 'turista', 'activo'), 'atractivo', '4', ['puntuacion' => 5]);
echo $valoracion->wasRecentlyCreated ? "created\n" : "updated\n";
PHP;
        $procesos = [];
        DB::beginTransaction();
        try {
            DB::table('atractivos')->where('id', 4)->lockForUpdate()->first();
            foreach ([1, 2] as $indice) {
                $proceso = new Process([PHP_BINARY, '-r', $codigo], base_path());
                $proceso->setInput(json_encode(config('database.connections.pgsql'), JSON_THROW_ON_ERROR));
                $proceso->setTimeout(20);
                $proceso->start();
                $procesos[] = $proceso;
            }
            foreach ($procesos as $proceso) {
                self::assertTrue($proceso->waitUntil(fn (string $tipo, string $salida): bool => str_contains($salida, 'ready')));
            }
            DB::commit();
            $resultados = [];
            foreach ($procesos as $proceso) {
                self::assertSame(0, $proceso->wait());
                $resultados[] = trim(str_replace('ready', '', $proceso->getOutput()));
            }
            sort($resultados);
            self::assertSame(['created', 'updated'], $resultados);
            self::assertSame(1, DB::table('valoraciones')->where('usuario_id', 42)->where('valorable_type', 'atractivo')->where('valorable_id', 4)->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($procesos as $proceso) {
                if ($proceso->isRunning()) {
                    $proceso->stop();
                }
            }
        }
    }
}
