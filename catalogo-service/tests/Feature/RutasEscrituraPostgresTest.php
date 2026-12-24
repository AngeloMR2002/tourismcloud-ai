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
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Tests\Concerns\EmpresaPredeterminadaPostgres;
use Tests\TestCase;

/** PostgreSQL real en un esquema desechable, archivos falsos y registro de JWT simulado. */
#[AllowMockObjectsWithoutExpectations]
class RutasEscrituraPostgresTest extends TestCase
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
        $this->esquema = 'rutas_escritura_test_'.bin2hex(random_bytes(8));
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
            '2026_10_11_193015_add_imagen_portada_to_actividades_and_rutas.php', '2026_11_18_044654_create_ruta_cargas_table.php', '2026_12_14_174222_add_organizacion_to_catalogo.php'] as $archivo) {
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
        if ($this->esquema !== null && preg_match('/\Arutas_escritura_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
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
        DB::statement("SELECT setval(pg_get_serial_sequence('rutas', 'id'), 7)");
        DB::table('ruta_paradas')->insert([
            ['id' => 1, 'ruta_id' => 7, 'atractivo_id' => 4, 'orden' => 2],
            ['id' => 2, 'ruta_id' => 7, 'atractivo_id' => 3, 'orden' => 1],
        ]);
        DB::statement("SELECT setval(pg_get_serial_sequence('ruta_paradas', 'id'), 2)");
    }

    private function enviar(string $metodo, string $sufijo, array|string|null $datos = null, string $tipo = 'application/json', string $operador = '42', array $claims = [])
    {
        $uri = '/api/operador/rutas'.$sufijo;
        $cuerpo = is_array($datos) ? json_encode((object) $datos, JSON_THROW_ON_ERROR) : ($datos ?? '');
        $token = JWT::encode(array_replace([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo', 'sub' => $operador,
            'rol' => 'operador_turistico', 'estado' => 'activo', 'org' => '1', 'iat' => time(), 'exp' => time() + 30,
            'jti' => bin2hex(random_bytes(16)), 'method' => $metodo, 'target' => $uri,
            'content_type' => $tipo, 'body_sha256' => hash('sha256', $cuerpo),
        ], $claims), $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);

        return $this->call($metodo, $uri, server: ['CONTENT_TYPE' => $tipo, 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token], content: $cuerpo);
    }

    private function datos(): array
    {
        return ['destino_id' => '9', 'nombre' => 'Nueva ruta', 'estado' => 'activo', 'paradas' => ['4', '3'],
            'descripcion' => 'Descripcion', 'distancia_km' => '3.20', 'duracion_estimada_min' => 60];
    }

    private function carga(string $operador = '42'): string
    {
        $foto = UploadedFile::fake()->image('foto.png');

        return $this->enviar('POST', '/cargas/portada', file_get_contents($foto->getPathname()), 'image/png', $operador)->assertCreated()->json('data.id');
    }

    public function test_crea_con_paradas_ordenadas_y_portada_opcional(): void
    {
        $this->preparar();
        $respuesta = $this->enviar('POST', '', $this->datos())->assertCreated()->assertJsonPath('data.nombre', 'Nueva ruta')
            ->assertJsonPath('data.paradas.0.atractivo.id', '4')->assertJsonPath('data.paradas.1.orden', 2)
            ->assertJsonPath('data.paradas_count', 2)->assertJsonPath('data.costo_entradas_referencial', '12.50');
        self::assertTrue(DB::table('rutas')->where('id', $respuesta->json('data.id'))->exists());
        $carga = $this->carga();
        $ruta = $this->enviar('POST', '', $this->datos() + ['portada_carga' => $carga])->assertCreated()->json('data.imagen_portada');
        Storage::disk('public')->assertExists($ruta);
        self::assertNotNull(DB::table('ruta_cargas')->where('id', $carga)->value('consumida_at'));
        $this->enviar('POST', '', $this->datos() + ['portada_carga' => $carga])->assertUnprocessable()->assertJsonValidationErrors('portada_carga');
    }

    public function test_patch_conserva_omitidos_limpia_nulos_y_reemplaza_paradas(): void
    {
        $this->preparar();
        $this->enviar('PATCH', '/7', ['nombre' => 'Editada'])->assertOk()->assertJsonPath('data.paradas.0.atractivo.id', '3')
            ->assertJsonPath('data.distancia_km', '2.50')->assertJsonPath('data.nombre', 'Editada');
        $this->enviar('PATCH', '/7', ['paradas' => ['4', '3'], 'descripcion' => null, 'distancia_km' => null, 'duracion_estimada_min' => null])
            ->assertOk()->assertJsonPath('data.paradas.0.atractivo.id', '4')->assertJsonPath('data.descripcion', null)
            ->assertJsonPath('data.distancia_km', null)->assertJsonPath('data.duracion_estimada_min', null);
        self::assertSame(2, DB::table('ruta_paradas')->where('ruta_id', 7)->count());
    }

    #[DataProvider('paradasInvalidas')]
    public function test_rechaza_paradas_invalidas_sin_alterar_ruta(array $paradas, string $caso): void
    {
        $this->preparar();
        if ($caso === 'inactiva') {
            DB::table('atractivos')->where('id', 3)->update(['estado' => 'inactivo']);
        } elseif ($caso === 'eliminada') {
            DB::table('atractivos')->where('id', 3)->update(['deleted_at' => now()]);
        }
        $this->enviar('PATCH', '/7', ['nombre' => 'No guardar', 'paradas' => $paradas])->assertUnprocessable();
        self::assertSame('Ruta cultural', DB::table('rutas')->where('id', 7)->value('nombre'));
        self::assertSame([3, 4], DB::table('ruta_paradas')->where('ruta_id', 7)->orderBy('orden')->pluck('atractivo_id')->all());
    }

    public static function paradasInvalidas(): iterable
    {
        yield 'insuficientes' => [['3'], ''];
        yield 'repetidas' => [['3', 3], ''];
        yield 'ajena' => [['3', '6'], ''];
        yield 'inexistente' => [['3', '999'], ''];
        yield 'inactiva' => [['3', '4'], 'inactiva'];
        yield 'eliminada' => [['3', '4'], 'eliminada'];
        yield 'objeto' => [['a' => '3', 'b' => '4'], ''];
    }

    public function test_destinos_propios_activos_y_excepcion_del_actual_inactivo(): void
    {
        $this->preparar();
        $this->enviar('POST', '', array_replace($this->datos(), ['destino_id' => '11']))->assertForbidden();
        $this->enviar('POST', '', array_replace($this->datos(), ['destino_id' => '10']))->assertUnprocessable()->assertJsonValidationErrors('destino_id');
        $this->enviar('PATCH', '/7', ['destino_id' => '11'])->assertForbidden();
        $this->enviar('PATCH', '/7', ['destino_id' => '10'])->assertUnprocessable()->assertJsonValidationErrors('destino_id');
        DB::table('destinos')->where('id', 9)->update(['estado' => 'inactivo']);
        $this->enviar('PATCH', '/7', ['destino_id' => '9', 'nombre' => 'Conservada'])->assertOk();
        DB::table('destinos')->where('id', 10)->update(['estado' => 'activo']);
        DB::table('atractivos')->where('id', 4)->update(['destino_id' => 10]);
        $this->enviar('PATCH', '/7', ['destino_id' => '10'])->assertUnprocessable()->assertJsonValidationErrors('paradas');
        $this->enviar('PATCH', '/7', ['destino_id' => '10', 'paradas' => ['5', '4']])->assertOk()->assertJsonPath('data.destino_id', '10');
    }

    public function test_otro_operador_no_puede_modificar_eliminar_ni_cambiar_estado(): void
    {
        $this->preparar();
        foreach ([['PATCH', '/7', ['nombre' => 'Ajena']], ['PATCH', '/7/estado', ['estado' => 'inactivo']], ['DELETE', '/7', null]] as [$metodo, $ruta, $datos]) {
            $this->enviar($metodo, $ruta, $datos, operador: '99')->assertForbidden();
        }
        self::assertSame('Ruta cultural', DB::table('rutas')->where('id', 7)->value('nombre'));
    }

    public function test_estado_es_explicito_idempotente_y_no_revalida_paradas_omitidas(): void
    {
        $this->preparar();
        DB::table('atractivos')->where('id', 3)->update(['estado' => 'inactivo']);
        foreach ([1, 2] as $intento) {
            $this->enviar('PATCH', '/7/estado', ['estado' => 'inactivo'])->assertOk()->assertJsonPath('data.estado', 'inactivo');
        }
        $this->enviar('PATCH', '/7/estado', ['estado' => 'activo', 'nombre' => 'No permitido'])->assertUnprocessable();
        $this->enviar('PATCH', '/7/estado', ['estado' => 'borrada'])->assertUnprocessable()->assertJsonValidationErrors('estado');
    }

    public function test_reemplazar_quitar_y_eliminar_limpian_solo_portadas_propias(): void
    {
        $this->preparar();
        Storage::disk('public')->put('atractivos/portadas/museo.png', 'compartida');
        $carga = $this->carga();
        $vieja = $this->enviar('PATCH', '/7', ['portada_carga' => $carga])->assertOk()->json('data.imagen_portada');
        $nueva = $this->enviar('PATCH', '/7', ['portada_carga' => $this->carga(), 'quitar_portada' => true])->assertOk()->json('data.imagen_portada');
        Storage::disk('public')->assertMissing($vieja);
        Storage::disk('public')->assertExists($nueva);
        $this->enviar('PATCH', '/7', ['quitar_portada' => true])->assertOk()->assertJsonPath('data.imagen_portada', null);
        Storage::disk('public')->assertMissing($nueva);
        $ultima = $this->enviar('PATCH', '/7', ['portada_carga' => $this->carga()])->assertOk()->json('data.imagen_portada');
        $this->enviar('DELETE', '/7')->assertNoContent();
        self::assertFalse(DB::table('rutas')->where('id', 7)->exists());
        self::assertSame(0, DB::table('ruta_paradas')->where('ruta_id', 7)->count());
        Storage::disk('public')->assertMissing($ultima);
        Storage::disk('public')->assertExists('atractivos/portadas/museo.png');
    }

    public function test_carga_ajena_caducada_o_inexistente_no_puede_consumirse(): void
    {
        $this->preparar();
        $ajena = $this->carga('99');
        $this->enviar('PATCH', '/7', ['portada_carga' => $ajena])->assertUnprocessable()->assertJsonValidationErrors('portada_carga');
        $caducada = $this->carga();
        DB::table('ruta_cargas')->where('id', $caducada)->update(['expira_at' => now()->subSecond()]);
        foreach ([$caducada, 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'] as $carga) {
            $this->enviar('PATCH', '/7', ['portada_carga' => $carga])->assertUnprocessable()->assertJsonValidationErrors('portada_carga');
        }
        self::assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_limpieza_retira_caducadas_consumidas_y_preserva_vigentes(): void
    {
        $this->preparar();
        $vigente = $this->carga();
        $caducada = $this->carga();
        $consumida = $this->carga();
        DB::table('ruta_cargas')->where('id', $caducada)->update(['expira_at' => now()->subSecond()]);
        $this->enviar('PATCH', '/7', ['portada_carga' => $consumida])->assertOk();
        $this->artisan('rutas:limpiar-cargas')->assertExitCode(0);
        self::assertSame([$vigente], DB::table('ruta_cargas')->pluck('id')->all());
        self::assertCount(1, Storage::disk('local')->allFiles());
        self::assertCount(1, Storage::disk('public')->allFiles());
    }

    public function test_fallo_de_transaccion_restaura_paradas_y_compensa_archivo_nuevo(): void
    {
        $this->preparar();
        $anterior = $this->enviar('PATCH', '/7', ['portada_carga' => $this->carga()])->assertOk()->json('data.imagen_portada');
        $carga = $this->carga();
        DB::unprepared("CREATE FUNCTION fallar_parada() RETURNS trigger LANGUAGE plpgsql AS 'BEGIN RAISE EXCEPTION ''fallo simulado''; END'; CREATE TRIGGER fallo BEFORE INSERT ON ruta_paradas FOR EACH ROW EXECUTE FUNCTION fallar_parada()");
        $this->enviar('PATCH', '/7', ['nombre' => 'No guardar', 'paradas' => ['4', '3'], 'portada_carga' => $carga])->assertStatus(500);
        self::assertSame('Ruta cultural', DB::table('rutas')->where('id', 7)->value('nombre'));
        self::assertSame([3, 4], DB::table('ruta_paradas')->where('ruta_id', 7)->orderBy('orden')->pluck('atractivo_id')->all());
        self::assertNull(DB::table('ruta_cargas')->where('id', $carga)->value('consumida_at'));
        self::assertSame([$anterior], Storage::disk('public')->allFiles());
        self::assertSame($anterior, DB::table('rutas')->where('id', 7)->value('imagen_portada'));
        self::assertCount(2, Storage::disk('local')->allFiles());
    }

    public function test_fallo_de_storage_no_persiste_ruta_ni_consume_carga(): void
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
            $this->enviar('POST', '', $this->datos() + ['portada_carga' => $carga])->assertStatus(500);
        } finally {
            Storage::set('public', $publico);
        }
        self::assertSame(1, DB::table('rutas')->count());
        self::assertNull(DB::table('ruta_cargas')->where('id', $carga)->value('consumida_at'));
    }

    #[DataProvider('datosInvalidos')]
    public function test_validacion_del_contrato_rechaza_datos_invalidos(array $datos): void
    {
        $this->preparar();
        $this->enviar('PATCH', '/7', $datos)->assertUnprocessable();
    }

    public static function datosInvalidos(): iterable
    {
        yield [['operador_id' => '99']];
        yield [['imagen_portada' => 'arbitraria.png']];
        yield [['destino_id' => '9223372036854775808']];
        yield [['nombre' => '']];
        yield [['duracion_estimada_min' => 14401]];
        yield [['distancia_km' => '-1']];
        yield [['quitar_portada' => 'true']];
        yield [['portada_carga' => null]];
    }

    public function test_json_firma_y_formatos_de_carga_se_validan_antes_de_escribir(): void
    {
        $this->preparar();
        $this->postJson('/api/operador/rutas', $this->datos())->assertUnauthorized();
        $this->enviar('POST', '', $this->datos(), claims: ['target' => '/api/operador/rutas/7'])->assertUnauthorized();
        $this->enviar('POST', '', '{"nombre":"A","nombre":"B"}')->assertStatus(400);
        $this->enviar('POST', '', '[1,2]')->assertStatus(400);
        $this->enviar('PATCH', '/7', '{"distancia_km":1.25}')->assertUnprocessable();
        $this->enviar('POST', '/cargas/portada', 'contenido', 'image/avif')->assertStatus(415);
        $this->enviar('POST', '/cargas/portada', str_repeat('x', 5120 * 1024 + 1), 'image/png')->assertStatus(413);
        $this->enviar('POST', '/cargas/portada', 'contenido', 'image/png')->assertUnprocessable();
        self::assertSame(1, DB::table('rutas')->count());
        self::assertSame(0, DB::table('ruta_cargas')->count());
    }
}
