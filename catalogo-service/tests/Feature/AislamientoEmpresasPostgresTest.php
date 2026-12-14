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
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Psr\Log\NullLogger;
use Tests\TestCase;

/**
 * Dos empresas comparten el catálogo: ninguna ve ni modifica los recursos de la
 * otra. El operador 42 y el proveedor 43 existen en ambas a propósito, para
 * comprobar que el aislamiento depende de la empresa y no solo del propietario.
 */
#[AllowMockObjectsWithoutExpectations]
class AislamientoEmpresasPostgresTest extends TestCase
{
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

    public function test_el_operador_solo_ve_y_modifica_los_atractivos_de_su_empresa(): void
    {
        $this->enviar('GET', '/api/operador/atractivos')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', '11')->assertJsonPath('data.1.id', '12');

        $this->enviar('GET', '/api/operador/atractivos/21')->assertNotFound();
        $this->enviar('PATCH', '/api/operador/atractivos/21', ['nombre' => 'Ajeno'])->assertNotFound();
        $this->enviar('DELETE', '/api/operador/atractivos/21')->assertNotFound();
        $this->assertSame('Laguna', DB::table('atractivos')->where('id', 21)->value('nombre'));
        $this->assertNull(DB::table('atractivos')->where('id', 21)->value('deleted_at'));

        $this->enviar('GET', '/api/operador/atractivos', claims: ['org' => '2'])->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', '21');
    }

    public function test_las_rutas_y_actividades_de_otra_empresa_no_existen_para_el_operador(): void
    {
        $this->enviar('GET', '/api/operador/rutas')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', '13');
        $this->enviar('GET', '/api/operador/rutas/23')->assertNotFound();
        $this->enviar('DELETE', '/api/operador/rutas/23')->assertNotFound();
        $this->enviar('GET', '/api/operador/actividades')->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', '15');
        $this->enviar('GET', '/api/operador/actividades/25')->assertNotFound();
        $this->assertSame(2, DB::table('rutas')->count());
    }

    public function test_no_se_crea_una_ruta_con_el_destino_ni_las_paradas_de_otra_empresa(): void
    {
        $this->enviar('POST', '/api/operador/rutas', ['destino_id' => 2, 'nombre' => 'Cruzada', 'estado' => 'activo', 'paradas' => [21, 22]])
            ->assertUnprocessable()->assertJsonValidationErrors('destino_id');
        $this->enviar('POST', '/api/operador/rutas', ['destino_id' => 1, 'nombre' => 'Mezclada', 'estado' => 'activo', 'paradas' => [11, 21]])
            ->assertUnprocessable()->assertJsonValidationErrors('paradas');

        $this->assertSame(2, DB::table('rutas')->count());
    }

    public function test_la_empresa_nunca_procede_del_cuerpo_de_la_peticion(): void
    {
        $this->enviar('POST', '/api/operador/rutas', ['destino_id' => 1, 'nombre' => 'Propia', 'estado' => 'activo', 'paradas' => [11, 12], 'organizacion_id' => 2])
            ->assertUnprocessable();
        $this->enviar('POST', '/api/operador/rutas', ['destino_id' => 1, 'nombre' => 'Propia', 'estado' => 'activo', 'paradas' => [11, 12]])
            ->assertCreated();

        $this->assertSame(1, DB::table('rutas')->where('nombre', 'Propia')->value('organizacion_id'));
    }

    public function test_el_proveedor_solo_ve_los_establecimientos_de_su_empresa(): void
    {
        $this->enviar('GET', '/api/proveedor/establecimientos', claims: ['sub' => '43', 'rol' => 'proveedor'])->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', '14');
        $this->enviar('GET', '/api/proveedor/establecimientos/24', claims: ['sub' => '43', 'rol' => 'proveedor'])->assertNotFound();
    }

    public function test_los_paneles_exigen_una_cuenta_de_empresa(): void
    {
        $this->enviar('GET', '/api/operador/atractivos', claims: ['org' => null])
            ->assertForbidden()->assertJsonPath('error.codigo', 'empresa_requerida');
        $this->enviar('GET', '/api/proveedor/establecimientos', claims: ['sub' => '43', 'rol' => 'proveedor', 'org' => null])
            ->assertForbidden()->assertJsonPath('error.codigo', 'empresa_requerida');
    }

    public function test_el_administrador_de_empresa_gestiona_solo_sus_destinos(): void
    {
        $administrador = ['sub' => '7', 'rol' => 'administrador', 'org' => '2'];

        $this->enviar('GET', '/api/admin/destinos', claims: $administrador)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 2);
        $this->enviar('GET', '/api/admin/destinos/1', claims: $administrador)->assertNotFound();
        $this->enviar('PATCH', '/api/admin/destinos/1/estado', ['estado' => 'inactivo'], $administrador)->assertNotFound();
        $this->enviar('POST', '/api/admin/destinos', ['nombre' => 'Caraz', 'pais' => 'Perú', 'estado' => 'activo', 'organizacion_id' => 1], $administrador)
            ->assertUnprocessable()->assertJsonValidationErrors('organizacion_id');
        $this->enviar('POST', '/api/admin/destinos', ['nombre' => 'Caraz', 'pais' => 'Perú', 'estado' => 'activo'], $administrador)
            ->assertCreated()->assertJsonPath('data.organizacion_id', 2);
        $this->assertSame('activo', DB::table('destinos')->where('id', 1)->value('estado'));
    }

    public function test_el_administrador_de_plataforma_ve_todo_pero_no_crea_destinos_sin_empresa(): void
    {
        $plataforma = ['sub' => '1', 'rol' => 'administrador_plataforma', 'org' => null];

        $this->enviar('GET', '/api/admin/destinos', claims: $plataforma)->assertOk()->assertJsonCount(2, 'data');
        $this->enviar('POST', '/api/admin/destinos', ['nombre' => 'Caraz', 'pais' => 'Perú', 'estado' => 'activo'], $plataforma)->assertForbidden();
        $this->enviar('PATCH', '/api/admin/destinos/1/estado', ['estado' => 'inactivo'], $plataforma)->assertForbidden();
        $this->assertSame(2, DB::table('destinos')->count());
        $this->assertSame(0, DB::table('destinos')->where('estado', 'inactivo')->count());
    }

    public function test_un_administrador_de_empresa_sin_empresa_y_otros_roles_no_gestionan_destinos(): void
    {
        $this->enviar('GET', '/api/admin/destinos', claims: ['sub' => '1', 'rol' => 'administrador', 'org' => null])
            ->assertForbidden()->assertJsonPath('error.codigo', 'empresa_requerida');
        $this->enviar('GET', '/api/admin/destinos', claims: ['sub' => '1', 'rol' => 'operador_turistico', 'org' => '1'])
            ->assertForbidden()->assertJsonPath('error.codigo', 'administrador_no_autorizado');
        $this->enviar('GET', '/api/admin/destinos', claims: ['sub' => '1', 'rol' => 'administrador_plataforma', 'org' => '1'])
            ->assertUnauthorized();
    }

    public function test_el_portal_publico_de_una_empresa_no_muestra_otra(): void
    {
        $ids = $this->getJson('/api/catalogo/atractivos?organizacion_id=2')->assertOk()->json('data.data.*.id');
        $this->assertEqualsCanonicalizing(['21', '22'], array_map('strval', $ids));
        $this->getJson('/api/catalogo/atractivos/11?organizacion_id=2')->assertNotFound();
        $this->getJson('/api/catalogo/destinos?organizacion_id=1')->assertOk()->assertJsonCount(1, 'data.data');
        $this->getJson('/api/catalogo/atractivos')->assertOk()->assertJsonCount(4, 'data.data');
        $this->getJson('/api/catalogo/atractivos?organizacion_id=abc')->assertUnprocessable()->assertJsonValidationErrors('organizacion_id');
    }

    public function test_la_consulta_interna_filtra_por_empresa_y_la_informa(): void
    {
        $this->enviar('GET', '/api/consulta-catalogo/atractivo?organizacion_id=2', claims: ['rol' => 'turista', 'org' => null])->assertOk()
            ->assertJsonCount(2, 'data.data')->assertJsonPath('data.data.0.organizacion_id', '2');
        $this->enviar('GET', '/api/consulta-catalogo/atractivo')->assertOk()->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.data.0.organizacion_id', '1');
        $this->enviar('GET', '/api/consulta-catalogo/categoria?organizacion_id=2', claims: ['rol' => 'turista', 'org' => null])
            ->assertOk()->assertJsonCount(1, 'data.data');
    }

    public function test_el_administrador_de_una_empresa_solo_modera_resenas_de_sus_recursos(): void
    {
        $moderador = ['sub' => '7', 'rol' => 'administrador', 'org' => '2', 'accion' => 'valoraciones.eliminar_terceros'];

        $this->enviar('DELETE', '/api/moderacion/valoraciones/1', claims: $moderador)->assertNotFound();
        $this->enviar('DELETE', '/api/moderacion/valoraciones/2', claims: $moderador)->assertNoContent();

        $this->assertSame([1], DB::table('valoraciones')->pluck('id')->all());
    }

    private function preparar(): void
    {
        DB::table('categorias_interes')->insert(['id' => 1, 'nombre' => 'Cultura']);
        foreach ([1 => ['Chimbote', 'Malecón', 'Plaza'], 2 => ['Huaraz', 'Laguna', 'Mirador']] as $empresa => [$destino, $primero, $segundo]) {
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
        foreach (['destinos', 'atractivos', 'rutas', 'establecimientos', 'actividades', 'valoraciones'] as $tabla) {
            DB::statement("SELECT setval(pg_get_serial_sequence('{$tabla}', 'id'), 100)");
        }
    }

    /** Identidad firmada por defecto: operador 42 de la empresa 1. */
    private function enviar(string $metodo, string $uri, ?array $datos = null, array $claims = []): TestResponse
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
}
