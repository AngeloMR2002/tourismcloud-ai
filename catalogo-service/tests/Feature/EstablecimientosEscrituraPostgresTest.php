<?php

namespace Tests\Feature;

use Firebase\JWT\JWT;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\PostgresConnection;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Tests\Concerns\EmpresaPredeterminadaPostgres;
use Tests\TestCase;

/** PostgreSQL real en un esquema desechable, archivos falsos y registro de JWT simulado. */
#[AllowMockObjectsWithoutExpectations]
class EstablecimientosEscrituraPostgresTest extends TestCase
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
        $config = getenv('ESTABLECIMIENTOS_TEST_DB');
        if (! is_string($config) || $config === '') {
            $this->markTestSkipped('Define ESTABLECIMIENTOS_TEST_DB con una conexión PostgreSQL de pruebas para ejecutar esta suite.');
        }
        $this->esquema = 'establecimientos_test_'.bin2hex(random_bytes(8));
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
        DB::statement('CREATE TABLE atractivos (id BIGSERIAL PRIMARY KEY)');
        foreach (['0001_01_01_000003_create_destinos_table.php', '0001_01_01_000004_create_categorias_interes_table.php',
            '0001_01_01_000007_create_establecimientos_table.php', '0001_01_01_000008_create_establecimiento_categoria_table.php',
            '0001_01_01_000009_create_horarios_table.php', '0001_01_01_000010_create_imagenes_table.php',
            '2026_11_17_000001_create_establecimiento_cargas_table.php', '2026_12_14_174222_add_organizacion_to_catalogo.php'] as $archivo) {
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
        if ($this->esquema !== null && preg_match('/\Aestablecimientos_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
            DB::statement('DROP SCHEMA IF EXISTS "'.$this->esquema.'" CASCADE');
            DB::purge('pgsql');
        }
        parent::tearDown();
    }

    private function preparar(): void
    {
        DB::table('destinos')->insert([
            ['id' => 9, 'nombre' => 'Propio', 'pais' => 'Perú', 'operador_id' => 99, 'estado' => 'inactivo'],
            ['id' => 10, 'nombre' => 'Ajeno', 'pais' => 'Perú', 'operador_id' => 98, 'estado' => 'activo'],
        ]);
        DB::table('categorias_interes')->insert([['id' => 3, 'nombre' => 'Cultura'], ['id' => 4, 'nombre' => 'Naturaleza']]);
    }

    private function datos(string $portada): array
    {
        return ['destino_id' => 9, 'nombre' => 'Museo', 'descripcion' => 'Historia', 'tipo' => 'hotel', 'direccion' => 'Calle 123', 'rango_precio' => 'Medio',
            'latitud' => '-13.5', 'longitud' => '-71.9', 'estado' => 'activo', 'categorias' => [3],
            'portada_carga' => $portada, 'horarios' => ['lunes' => ['abre' => '09:00', 'cierra' => '18:00']]];
    }

    private function carga(string $tipo = 'portada', string $proveedor = '42'): string
    {
        $archivo = UploadedFile::fake()->image('foto.png');
        $bytes = file_get_contents($archivo->getPathname());

        return $this->enviar('POST', '/cargas/'.$tipo, $bytes, 'image/png', $proveedor)->assertCreated()->json('data.id');
    }

    private function enviar(string $metodo, string $sufijo, array|string|null $datos = null, string $tipo = 'application/json', string $proveedor = '42')
    {
        $uri = '/api/proveedor/establecimientos'.$sufijo;
        $cuerpo = is_array($datos) ? json_encode((object) $datos, JSON_THROW_ON_ERROR) : ($datos ?? '');
        $token = JWT::encode([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo', 'sub' => $proveedor,
            'rol' => 'proveedor', 'estado' => 'activo', 'org' => '1', 'iat' => time(), 'exp' => time() + 30,
            'jti' => bin2hex(random_bytes(16)), 'method' => $metodo, 'target' => $uri,
            'content_type' => $tipo, 'body_sha256' => hash('sha256', $cuerpo),
        ], $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);

        return $this->call($metodo, $uri, server: ['CONTENT_TYPE' => $tipo, 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token], content: $cuerpo);
    }

    public function test_crea_con_portada_categorias_horarios_y_galeria_en_destino_inactivo(): void
    {
        $this->preparar();
        $portada = $this->carga();
        $galeria = $this->carga('galeria');
        $respuesta = $this->enviar('POST', '', $this->datos($portada) + ['galeria_cargas' => [$galeria]])
            ->assertCreated()->assertJsonPath('data.categorias.0.id', '3')->assertJsonPath('data.horarios.lunes.abre', '09:00')
            ->assertJsonCount(1, 'data.imagenes')->assertJsonPath('data.proveedor_id', '42');
        Storage::disk('public')->assertExists($respuesta->json('data.imagen_portada'));
        $this->assertDatabaseHas('establecimientos', ['id' => $respuesta->json('data.id'), 'destino_id' => 9]);
        $this->assertDatabaseHas('establecimiento_categoria', ['establecimiento_id' => $respuesta->json('data.id'), 'categoria_id' => 3]);
        $this->enviar('POST', '', $this->datos($portada))->assertUnprocessable()->assertJsonValidationErrors('portada_carga');
        $this->assertDatabaseCount('establecimientos', 1);
    }

    public function test_patch_conserva_omitidos_y_reemplaza_categorias_y_horarios(): void
    {
        $this->preparar();
        $id = $this->enviar('POST', '', $this->datos($this->carga()))->assertCreated()->json('data.id');
        $this->enviar('PATCH', '/'.$id, ['nombre' => 'Nuevo'])->assertOk()->assertJsonPath('data.rango_precio', 'Medio')
            ->assertJsonPath('data.horarios.lunes.abre', '09:00')->assertJsonPath('data.categorias.0.id', '3');
        $this->enviar('PATCH', '/'.$id, ['categorias' => [4], 'horarios' => new \stdClass])->assertOk()
            ->assertJsonPath('data.categorias.0.id', '4')->assertJsonCount(0, 'data.horarios');
        $this->assertDatabaseMissing('establecimiento_categoria', ['establecimiento_id' => $id, 'categoria_id' => 3]);
        $this->assertDatabaseCount('horarios', 0);
    }

    public function test_ajeno_no_modifica_y_propietario_puede_cambiar_a_otro_destino(): void
    {
        $this->preparar();
        $id = $this->enviar('POST', '', $this->datos($this->carga()))->assertCreated()->json('data.id');
        $this->enviar('PATCH', '/'.$id, ['nombre' => 'Robo'], proveedor: '43')->assertForbidden();
        $this->enviar('DELETE', '/'.$id, proveedor: '43')->assertForbidden();
        $this->enviar('PATCH', '/'.$id.'/estado', ['estado' => 'inactivo'], proveedor: '43')->assertForbidden();
        $this->enviar('PATCH', '/'.$id, ['destino_id' => 10])->assertOk()->assertJsonPath('data.destino_id', '10');
        $this->assertDatabaseHas('establecimientos', ['id' => $id, 'nombre' => 'Museo', 'destino_id' => 10, 'proveedor_id' => 42, 'deleted_at' => null]);
    }

    public function test_reemplazar_portada_y_eliminar_imagen_respetan_propiedad(): void
    {
        $this->preparar();
        $respuesta = $this->enviar('POST', '', $this->datos($this->carga()) + ['galeria_cargas' => [$this->carga('galeria')]])->assertCreated();
        $id = $respuesta->json('data.id');
        $anterior = $respuesta->json('data.imagen_portada');
        $imagen = $respuesta->json('data.imagenes.0.id');
        $this->enviar('DELETE', '/'.$id.'/imagenes/'.$imagen, proveedor: '43')->assertForbidden();
        $this->enviar('DELETE', '/'.$id.'/imagenes/999')->assertNotFound();
        $this->enviar('DELETE', '/'.$id.'/imagenes/'.$imagen)->assertNoContent();
        $this->assertDatabaseCount('imagenes', 0);
        $archivo = UploadedFile::fake()->image('nueva.png');
        $bytes = file_get_contents($archivo->getPathname());
        $nueva = $this->enviar('POST', '/'.$id.'/portada', $bytes, 'image/png')->assertOk()->json('data.imagen_portada');
        Storage::disk('public')->assertMissing($anterior);
        Storage::disk('public')->assertExists($nueva);
    }

    public function test_estado_es_explicito_y_eliminacion_es_logica_con_archivos_conservados(): void
    {
        $this->preparar();
        $respuesta = $this->enviar('POST', '', $this->datos($this->carga()))->assertCreated();
        $id = $respuesta->json('data.id');
        foreach (['inactivo', 'inactivo', 'activo'] as $estado) {
            $this->enviar('PATCH', '/'.$id.'/estado', ['estado' => $estado])->assertOk()->assertJsonPath('data.estado', $estado);
        }
        $this->enviar('DELETE', '/'.$id)->assertNoContent();
        $this->assertSoftDeleted('establecimientos', ['id' => $id]);
        Storage::disk('public')->assertExists($respuesta->json('data.imagen_portada'));
        $this->enviar('PATCH', '/'.$id, ['nombre' => 'Resucitar'])->assertNotFound();
        $this->getJson('/api/catalogo/establecimientos/'.$id)->assertNotFound();
    }

    public function test_cargas_ajenas_caducadas_o_de_tipo_incorrecto_no_se_consumen(): void
    {
        $this->preparar();
        foreach ([$this->carga(proveedor: '43'), $this->carga('galeria')] as $carga) {
            $this->enviar('POST', '', $this->datos($carga))->assertUnprocessable()->assertJsonValidationErrors('portada_carga');
        }
        $caducada = $this->carga();
        DB::table('establecimiento_cargas')->where('id', $caducada)->update(['expira_at' => now()->subMinute()]);
        $this->enviar('POST', '', $this->datos($caducada))->assertUnprocessable();
        $this->assertDatabaseCount('establecimientos', 0);
        self::assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_rollback_elimina_copias_publicas_y_deja_cargas_reutilizables(): void
    {
        $this->preparar();
        $carga = $this->carga();
        $datos = $this->datos($carga) + ['galeria_cargas' => [(string) Str::uuid()]];
        $this->enviar('POST', '', $datos)->assertUnprocessable();
        $this->assertDatabaseCount('establecimientos', 0);
        $this->assertDatabaseHas('establecimiento_cargas', ['id' => $carga, 'consumida_at' => null]);
        self::assertSame([], Storage::disk('public')->allFiles());
        $this->enviar('POST', '', $this->datos($carga))->assertCreated();
    }

    public function test_reemplazo_fallido_conserva_portada_anterior_y_no_consume_carga(): void
    {
        $this->preparar();
        $respuesta = $this->enviar('POST', '', $this->datos($this->carga()))->assertCreated();
        $nueva = $this->carga();
        $this->enviar('PATCH', '/'.$respuesta->json('data.id'), [
            'portada_carga' => $nueva, 'galeria_cargas' => [(string) Str::uuid()],
        ])->assertUnprocessable();
        Storage::disk('public')->assertExists($respuesta->json('data.imagen_portada'));
        self::assertCount(1, Storage::disk('public')->allFiles());
        $this->assertDatabaseHas('establecimientos', ['id' => $respuesta->json('data.id'), 'imagen_portada' => $respuesta->json('data.imagen_portada')]);
        $this->assertDatabaseHas('establecimiento_cargas', ['id' => $nueva, 'consumida_at' => null]);
    }

    public function test_endpoint_galeria_agrega_lote_y_rechaza_cargas_duplicadas(): void
    {
        $this->preparar();
        $id = $this->enviar('POST', '', $this->datos($this->carga()))->assertCreated()->json('data.id');
        $primera = $this->carga('galeria');
        $segunda = $this->carga('galeria');
        $this->enviar('POST', '/'.$id.'/imagenes', ['cargas' => [$primera, $segunda]])->assertOk()
            ->assertJsonCount(2, 'data.imagenes')->assertJsonPath('data.imagenes.0.orden', 0)
            ->assertJsonPath('data.imagenes.1.orden', 1);
        $tercera = $this->carga('galeria');
        $this->enviar('POST', '/'.$id.'/imagenes', ['cargas' => [$tercera, $tercera]])->assertUnprocessable();
        $this->enviar('POST', '/'.$id.'/imagenes', ['cargas' => [$tercera]], proveedor: '43')->assertForbidden();
        $this->assertDatabaseCount('imagenes', 2);
        $this->assertDatabaseHas('establecimiento_cargas', ['id' => $tercera, 'consumida_at' => null]);
    }

    public function test_fallo_de_storage_no_persiste_establecimiento_ni_consume_carga(): void
    {
        $this->preparar();
        $carga = $this->carga();
        $publico = Storage::disk('public');
        $fallido = $this->getMockBuilder(FilesystemAdapter::class)
            ->disableOriginalConstructor()->onlyMethods(['put', 'delete'])->getMock();
        $fallido->expects(self::once())->method('put')->willReturn(false);
        $fallido->method('delete')->willReturn(true);
        Storage::set('public', $fallido);
        try {
            $this->enviar('POST', '', $this->datos($carga))->assertStatus(500);
        } finally {
            Storage::set('public', $publico);
        }
        $this->assertDatabaseCount('establecimientos', 0);
        $this->assertDatabaseHas('establecimiento_cargas', ['id' => $carga, 'consumida_at' => null]);
        self::assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_limpieza_elimina_solo_temporales_caducados_o_consumidos(): void
    {
        $this->preparar();
        $usada = $this->carga();
        $vigente = $this->carga();
        $caducada = $this->carga();
        $respuesta = $this->enviar('POST', '', $this->datos($usada))->assertCreated();
        DB::table('establecimiento_cargas')->where('id', $caducada)->update(['expira_at' => now()->subMinute()]);
        $this->artisan('establecimientos:limpiar-cargas')->assertSuccessful();
        $this->assertDatabaseCount('establecimiento_cargas', 1);
        $this->assertDatabaseHas('establecimiento_cargas', ['id' => $vigente]);
        Storage::disk('public')->assertExists($respuesta->json('data.imagen_portada'));
        self::assertCount(1, Storage::disk('local')->allFiles());
    }

    #[DataProvider('datosInvalidos')]
    public function test_datos_invalidos_no_crean_establecimientos(array $cambios, string $campo): void
    {
        $this->preparar();
        $this->enviar('POST', '', array_replace($this->datos((string) Str::uuid()), $cambios))
            ->assertUnprocessable()->assertJsonValidationErrors($campo);
        $this->assertDatabaseCount('establecimientos', 0);
    }

    public static function datosInvalidos(): iterable
    {
        yield 'sin portada' => [['portada_carga' => null], 'portada_carga'];
        yield 'descripcion requerida' => [['descripcion' => ''], 'descripcion'];
        yield 'coordenada invalida' => [['latitud' => '91'], 'latitud'];
        yield 'rango invalido' => [['rango_precio' => 'barato'], 'rango_precio'];
        yield 'tipo invalido' => [['tipo' => 'bar'], 'tipo'];
        yield 'direccion requerida' => [['direccion' => ''], 'direccion'];
        yield 'direccion larga' => [['direccion' => str_repeat('a', 256)], 'direccion'];
        yield 'destino inexistente' => [['destino_id' => 999], 'destino_id'];
        yield 'categoria inexistente' => [['categorias' => [999]], 'categorias.0'];
        yield 'sin categorias' => [['categorias' => []], 'categorias'];
        yield 'horario incompleto' => [['horarios' => ['lunes' => ['abre' => '09:00']]], 'horarios.lunes'];
        yield 'horario invertido' => [['horarios' => ['lunes' => ['abre' => '18:00', 'cierra' => '09:00']]], 'horarios.lunes'];
        yield 'dia invalido' => [['horarios' => ['festivo' => null]], 'horarios'];
        yield 'ruta arbitraria' => [['imagen_portada' => '../otro.jpg'], 'datos'];
        yield 'suplantacion' => [['proveedor_id' => 43], 'datos'];
        yield 'galeria excesiva' => [['galeria_cargas' => array_map(fn () => (string) Str::uuid(), range(1, 6))], 'galeria_cargas'];
    }

    public function test_rechaza_archivos_falsos_grandes_y_firma_ausente(): void
    {
        $this->enviar('POST', '/cargas/portada', 'no es imagen', 'image/png')->assertUnprocessable();
        $this->enviar('POST', '/cargas/portada', str_repeat('x', 2000 * 1024 + 1), 'image/png')->assertUnprocessable();
        $this->enviar('POST', '/cargas/portada', '<svg/>', 'image/svg+xml')->assertStatus(415);
        foreach ([['POST', ''], ['PATCH', '/1'], ['DELETE', '/1'], ['PATCH', '/1/estado'], ['POST', '/cargas/portada'], ['POST', '/1/portada'], ['POST', '/1/imagenes'], ['DELETE', '/1/imagenes/1']] as [$metodo, $sufijo]) {
            $this->json($metodo, '/api/proveedor/establecimientos'.$sufijo)->assertUnauthorized();
        }
        $this->assertDatabaseCount('establecimiento_cargas', 0);
    }
}
