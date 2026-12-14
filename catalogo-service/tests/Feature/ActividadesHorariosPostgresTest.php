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
class ActividadesHorariosPostgresTest extends TestCase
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
        $config = getenv('ACTIVIDADES_HORARIOS_TEST_DB');
        if (! is_string($config) || $config === '') {
            $this->markTestSkipped('Define ACTIVIDADES_HORARIOS_TEST_DB con una conexión PostgreSQL de pruebas para ejecutar esta suite.');
        }
        $this->esquema = 'actividades_horarios_test_'.bin2hex(random_bytes(8));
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
        (require database_path('migrations/2026_11_22_221847_add_horarios_to_actividades.php'))->up();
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
        if ($this->esquema !== null && preg_match('/\Aactividades_horarios_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
            DB::statement('DROP SCHEMA IF EXISTS "'.$this->esquema.'" CASCADE');
            DB::purge('pgsql');
        }
        parent::tearDown();
    }

    private function preparar(): void
    {
        DB::table('destinos')->insert(['id' => 9, 'nombre' => 'Destino', 'pais' => 'Peru', 'estado' => 'activo', 'operador_id' => 42]);
    }

    public function test_identificadores_publicos_fuera_de_rango_se_rechazan_sin_error_interno(): void
    {
        foreach (['999999999999999999999999999999', '9223372036854775808', '0'] as $id) {
            $this->getJson('/api/catalogo/actividades/'.$id)->assertNotFound();
        }
        $this->getJson('/api/catalogo/actividades/9223372036854775807')->assertNotFound();
    }

    private function enviar(string $metodo, string $ruta, array $datos = [])
    {
        $cuerpo = $metodo === 'GET' ? '' : json_encode((object) $datos, JSON_THROW_ON_ERROR);
        $token = JWT::encode(['ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo', 'sub' => '42', 'rol' => 'operador_turistico', 'estado' => 'activo', 'org' => '1',
            'iat' => time(), 'exp' => time() + 30, 'jti' => bin2hex(random_bytes(16)), 'method' => $metodo, 'target' => $ruta, 'content_type' => 'application/json', 'body_sha256' => hash('sha256', $cuerpo)], $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);

        return $this->call($metodo, $ruta, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token], content: $cuerpo);
    }

    public function test_creacion_actualizacion_y_consultas_conservan_horarios(): void
    {
        $this->preparar();
        $uri = '/api/operador/actividades';
        $creada = $this->enviar('POST', $uri, ['destino_id' => '9', 'nombre' => 'Actividad', 'costo' => '5.00', 'estado' => 'activo', 'horarios' => (object) ['lunes' => (object) ['abre' => '09:00', 'cierra' => '12:00']]])
            ->assertCreated()->assertJsonPath('data.horarios.lunes.abre', '09:00')->assertJsonPath('data.horarios_configurados', true)->json('data.id');
        self::assertSame(1, DB::table('horarios')->where('actividad_id', $creada)->count());
        $this->getJson('/api/catalogo/actividades/'.$creada)->assertOk()->assertJsonPath('data.horarios.lunes.cierra', '12:00');
        $this->getJson('/api/catalogo/actividades')->assertOk()->assertJsonPath('data.data.0.horarios.lunes.abre', '09:00');
        $this->enviar('PATCH', $uri.'/'.$creada, ['nombre' => 'Editada'])->assertOk()->assertJsonPath('data.horarios.lunes.abre', '09:00');
        $this->enviar('GET', '/api/consulta-catalogo/actividad')->assertOk()->assertJsonPath('data.data.0.horarios.lunes.abre', '09:00');
        $this->enviar('PATCH', $uri.'/'.$creada, ['horarios' => (object) []])->assertOk()->assertJsonPath('data.horarios', [])->assertJsonPath('data.horarios_configurados', true);
        self::assertSame(0, DB::table('horarios')->where('actividad_id', $creada)->count());
    }

    public function test_sin_horarios_es_disponibilidad_sin_confirmar_y_los_invalidos_no_se_guardan(): void
    {
        $this->preparar();
        $uri = '/api/operador/actividades';
        $datos = ['destino_id' => '9', 'nombre' => 'Actividad', 'costo' => '0', 'estado' => 'activo'];
        $id = $this->enviar('POST', $uri, $datos)->assertCreated()->assertJsonPath('data.horarios_configurados', false)->json('data.id');
        foreach ([(object) ['lunes' => (object) ['abre' => '15:00', 'cierra' => '10:00']], (object) ['lunes' => (object) ['abre' => '09:00']], (object) ['festivo' => null], (object) ['martes' => (object) ['abre' => '25:00', 'cierra' => '26:00']]] as $horarios) {
            $this->enviar('PATCH', $uri.'/'.$id, ['horarios' => $horarios])->assertUnprocessable();
        }
        self::assertSame(0, DB::table('horarios')->count());
    }

    public function test_un_fallo_al_guardar_horarios_revierte_toda_la_actualizacion(): void
    {
        $this->preparar();
        $uri = '/api/operador/actividades';
        $id = $this->enviar('POST', $uri, ['destino_id' => '9', 'nombre' => 'Actividad', 'costo' => '0', 'estado' => 'activo'])->assertCreated()->json('data.id');
        DB::unprepared("CREATE FUNCTION fallar_horario() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RAISE EXCEPTION ''fallo simulado''; END'; CREATE TRIGGER fallo BEFORE INSERT ON horarios FOR EACH ROW EXECUTE FUNCTION fallar_horario()");
        $this->enviar('PATCH', $uri.'/'.$id, ['nombre' => 'No guardar', 'horarios' => (object) ['lunes' => (object) ['abre' => '09:00', 'cierra' => '12:00']]])->assertStatus(500);
        self::assertSame('Actividad', DB::table('actividades')->where('id', $id)->value('nombre'));
        self::assertFalse(DB::table('actividades')->where('id', $id)->value('horarios_configurados'));
        self::assertSame(0, DB::table('horarios')->count());
    }
}
