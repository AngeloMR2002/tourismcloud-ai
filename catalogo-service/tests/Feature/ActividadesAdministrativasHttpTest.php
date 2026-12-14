<?php

namespace Tests\Feature;

use App\Auth\IdentidadVerificada;
use App\Modules\Actividades\Models\Actividad;
use App\Modules\Actividades\Services\ActividadService;
use App\Modules\Atractivos\Models\CategoriaInteres;
use App\Modules\Destinos\Models\Destino;
use Firebase\JWT\JWT;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Cache\CacheManager;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\PostgresConnection;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\NullLogger;
use RuntimeException;
use Tests\TestCase;

/**
 * HTTP, middleware, firma JWT y extractor reales. Servicio y almacenamiento
 * simulados: no acredita atomicidad de caché, SQL ni concurrencia PostgreSQL.
 */
#[AllowMockObjectsWithoutExpectations]
final class ActividadesAdministrativasHttpTest extends TestCase
{
    private ActividadService&MockObject $servicio;

    private string $secreto;

    private array $consumidas = [];

    private int $intentosConsumo = 0;

    private int $selecciones = 0;

    private bool $fallarAlmacen = false;

    private bool $detalleAusente = false;

    private array $consultas = [];

    private ?array $destinosSimulados = null;

    private ?array $categoriasSimuladas = null;

    public function createApplication()
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(self::class);
        // Usar un .env de prueba vacío, sin leer credenciales del proyecto.
        $app->beforeBootstrapping(LoadEnvironmentVariables::class, static function ($app): void {
            $app->useEnvironmentPath(__DIR__.'/__sin_archivos_de_entorno__');
        });
        $app->afterResolving('db', static function ($db): void {
            foreach (['pgsql', 'sqlite', 'mysql', 'mariadb', 'sqlsrv'] as $driver) {
                $db->extend($driver, static fn () => throw new LogicException('Conexión real prohibida en esta suite.'));
            }
        });
        $app->instance('log', new NullLogger);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->secreto = bin2hex(random_bytes(48));
        config()->set([
            'app.debug' => false,
            'identidad_firmada' => [
                'version' => 1, 'emisor' => 'tourismcloud-monolito', 'audiencia' => 'tourismcloud-catalogo',
                'algoritmo' => 'HS256', 'vigencia_maxima' => 30, 'tolerancia_reloj' => 5,
                'tipo' => 'tourismcloud-admin+jwt', 'identificador_clave' => 'catalogo-v1', 'secreto' => $this->secreto,
            ],
            'cache.stores.afirmaciones' => ['driver' => 'database', 'connection' => 'pgsql_afirmaciones', 'table' => 'identidad_afirmaciones_cache'],
            'database.default' => 'pgsql',
            'database.connections.pgsql' => ['driver' => 'pgsql', 'database' => 'solo_simulacion'],
        ]);

        $conexion = $this->getMockBuilder(PostgresConnection::class)
            ->setConstructorArgs([static fn () => throw new LogicException('PDO prohibido en esta suite.')])
            ->onlyMethods(['select'])->getMock();
        $conexion->method('select')->willReturnCallback(function ($sql, $bindings = []): array {
            $this->selecciones++;
            $this->consultas[] = [$sql, $bindings];
            if (str_contains($sql, 'from "actividades"')) {
                return $this->detalleAusente ? [] : [(object) [
                    'id' => 7, 'destino_id' => 9, 'nombre' => 'Paseo', 'costo' => '12.30', 'estado' => 'inactivo',
                ]];
            }
            if (str_contains($sql, 'from "destinos"')) {
                if ($this->destinosSimulados !== null) {
                    return array_values(array_filter(
                        $this->destinosSimulados,
                        static fn (object $destino): bool => in_array((string) $destino->operador_id, array_map('strval', $bindings), true)
                    ));
                }

                return [(object) [
                    'id' => 9,
                    'nombre' => 'Destino propio',
                    'estado' => 'inactivo',
                    'operador_id' => 42,
                ]];
            }

            if (str_contains($sql, 'from "categorias_interes"')) {
                return $this->categoriasSimuladas ?? [];
            }
            throw new LogicException('Selección no prevista en la simulación.');
        });
        $this->app->make('db')->extend('pgsql', static fn () => $conexion);

        $conexionAfirmaciones = $this->createStub(PostgresConnection::class);
        $conexionAfirmaciones->method('getName')->willReturn('pgsql_afirmaciones');
        $conexionAfirmaciones->method('getDriverName')->willReturn('pgsql');
        $conexionAfirmaciones->method('getDatabaseName')->willReturn('tourism_catalogo');
        $conexionAfirmaciones->method('getConfig')->willReturnCallback(static function ($opcion): array {
            self::assertSame('options', $opcion);

            return [\PDO::ATTR_PERSISTENT => false];
        });
        $conexionAfirmaciones->method('transactionLevel')->willReturn(0);
        $almacen = $this->createMock(DatabaseStore::class);
        $almacen->method('getConnection')->willReturn($conexionAfirmaciones);
        $almacen->method('add')->willReturnCallback(function ($clave, $valor, $segundos): bool {
            $this->intentosConsumo++;
            if ($this->fallarAlmacen) {
                throw new RuntimeException('Fallo privado simulado.');
            }
            self::assertSame(1, $valor);
            self::assertGreaterThan(0, $segundos);
            self::assertLessThanOrEqual(35, $segundos);
            if (isset($this->consumidas[$clave])) {
                return false;
            }
            $this->consumidas[$clave] = true;

            return true;
        });
        $cache = $this->createMock(CacheManager::class);
        $cache->method('store')->with('afirmaciones')->willReturn(new Repository($almacen));
        Cache::swap($cache);
        $this->servicio = $this->createMock(ActividadService::class);
        $this->app->instance(ActividadService::class, $this->servicio);
        $this->app->instance('filesystem', new class
        {
            public function disk(...$argumentos): never
            {
                throw new LogicException('Acceso a archivos prohibido en esta suite.');
            }
        });
    }

    public function test_rutas_publicas_intactas_y_orden_de_middleware_administrativo(): void
    {
        $publicas = [];
        $administrativas = [];
        foreach ($this->app->make('router')->getRoutes() as $ruta) {
            if ($ruta->uri() === 'api/catalogo/actividades' || str_starts_with($ruta->uri(), 'api/catalogo/actividades/')) {
                $publicas[] = $ruta->uri();
                self::assertNotContains('identidad.firmada', $ruta->gatherMiddleware());
                self::assertNotContains('operador.activo', $ruta->gatherMiddleware());
            }
            if (str_starts_with($ruta->uri(), 'api/operador/actividades')) {
                $administrativas[] = $ruta;
                self::assertSame(['api', 'identidad.firmada', 'operador.activo', 'empresa.identidad'], $ruta->gatherMiddleware());
            }
        }
        $esperadas = ['api/catalogo/actividades', 'api/catalogo/actividades/{id}'];
        sort($esperadas);
        sort($publicas);
        self::assertSame($esperadas, $publicas);
        self::assertCount(10, $administrativas);
        $this->get('/api/catalogo/estado')->assertOk()->assertExactJson(['servicio' => 'catalogo', 'estado' => 'activo']);
    }

    #[DataProvider('endpoints')]
    public function test_todas_las_rutas_rechazan_ausencia_de_jwt(string $metodo, string $uri): void
    {
        $this->call($metodo, $uri)->assertStatus(401)
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('WWW-Authenticate', 'Bearer')
            ->assertJsonPath('error.codigo', 'identidad_no_autenticada');
        self::assertSame(0, $this->intentosConsumo);
        self::assertSame(0, $this->selecciones);
    }

    public static function endpoints(): iterable
    {
        yield ['GET', '/api/operador/actividades'];
        yield ['POST', '/api/operador/actividades'];
        yield ['GET', '/api/operador/actividades/7'];
        yield ['PATCH', '/api/operador/actividades/7'];
        yield ['DELETE', '/api/operador/actividades/7'];
        yield ['PATCH', '/api/operador/actividades/7/estado'];

        // Nuevas opciones administrativas
        yield ['GET', '/api/operador/actividades/destinos'];
        yield ['GET', '/api/operador/actividades/categorias'];
    }

    public function test_listado_con_jwt_real_utiliza_identidad_y_filtros(): void
    {
        $this->servicio->expects(self::once())->method('listarDelOperador')
            ->with(self::callback(static fn (IdentidadVerificada $id): bool => $id->identificador === '42'), ['estado' => 'inactivo', 'page' => '2'])
            ->willReturn(new LengthAwarePaginator(new Collection([$this->actividad()]), 16, 15, 2));
        $this->enviar('GET', '/api/operador/actividades?estado=inactivo&page=2')
            ->assertOk()->assertJsonPath('data.per_page', 15)->assertJsonPath('data.current_page', 2)
            ->assertJsonPath('data.data.0.id', '7');
        self::assertSame(1, $this->intentosConsumo);
        self::assertSame(0, $this->selecciones);
    }

    public function test_creacion_preserva_cadenas_y_costo_a_pesar_de_middleware_global(): void
    {
        $datos = ['destino_id' => '9', 'nombre' => '  Paseo  ', 'costo' => '12.30', 'estado' => 'activo', 'descripcion' => '', 'categorias' => null];
        $this->servicio->expects(self::once())->method('crear')->with(self::isInstanceOf(IdentidadVerificada::class), $datos)
            ->willReturn($this->actividad());
        $this->enviar('POST', '/api/operador/actividades', json_encode($datos, JSON_THROW_ON_ERROR))
            ->assertStatus(201)->assertJsonPath('data.costo', '12.30')->assertJsonMissingPath('data.destino.operador_id');
    }

    public function test_actualizacion_parcial_no_mezcla_query_y_cuerpo(): void
    {
        $this->servicio->expects(self::once())->method('actualizar')
            ->with(self::isInstanceOf(IdentidadVerificada::class), self::callback(static fn (Actividad $a): bool => (string) $a->getKey() === '7'), ['costo' => '0.01'])
            ->willReturn($this->actividad());
        $this->enviar('PATCH', '/api/operador/actividades/7?nombre=Ignorar', '{"costo":"0.01"}')
            ->assertOk()->assertJsonPath('data.id', '7');
        self::assertSame(1, $this->selecciones);
    }

    public function test_detalle_exitoso_usa_propiedad_y_admite_inactivos(): void
    {
        $this->enviar('GET', '/api/operador/actividades/7')->assertOk()
            ->assertJsonPath('data.id', '7')->assertJsonPath('data.estado', 'inactivo')
            ->assertJsonPath('data.destino.estado', 'inactivo')->assertJsonPath('data.costo', '12.30')
            ->assertJsonMissingPath('data.destino.operador_id');
        [$sql, $bindings] = $this->consultas[0];
        self::assertStringContainsString('exists', $sql);
        self::assertStringContainsString('"destinos"."operador_id"', $sql);
        self::assertContains('42', $bindings);
        self::assertNotContains('activo', $bindings);
    }

    public function test_detalle_fuera_de_consulta_autorizada_devuelve_404(): void
    {
        $this->detalleAusente = true;
        $this->enviar('GET', '/api/operador/actividades/7')->assertStatus(404)
            ->assertJsonPath('error.codigo', 'actividad_no_encontrada')->assertJsonMissingPath('data');
    }

    public function test_id_fuera_de_bigint_devuelve_404_sin_seleccionar(): void
    {
        $this->enviar('GET', '/api/operador/actividades/9223372036854775808')->assertStatus(404);
        self::assertSame(0, $this->selecciones);
    }

    public function test_eliminar_y_alternar_estado_delegan_al_servicio(): void
    {
        $this->servicio->expects(self::once())->method('eliminar')->with(self::isInstanceOf(IdentidadVerificada::class), self::isInstanceOf(Actividad::class));
        $this->servicio->expects(self::once())->method('toggleEstado')->willReturn($this->actividad());
        $this->enviar('DELETE', '/api/operador/actividades/7')->assertNoContent();
        $this->enviar('PATCH', '/api/operador/actividades/7/estado')->assertOk()->assertJsonPath('data.estado', 'activo');
        self::assertSame(2, $this->intentosConsumo);
    }

    #[DataProvider('rolesDenegados')]
    public function test_rol_o_estado_no_permitidos_devuelven_403_despues_de_autenticar(string $rol, string $estado): void
    {
        $this->servicio->expects(self::never())->method('crear');
        $this->enviar('POST', '/api/operador/actividades', '{}', claims: ['rol' => $rol, 'estado' => $estado])
            ->assertStatus(403)->assertJsonPath('error.codigo', 'operador_no_autorizado');
        self::assertSame(1, $this->intentosConsumo);
    }

    public static function rolesDenegados(): iterable
    {
        yield ['administrador', 'activo'];
        yield ['operador_turistico', 'inactivo'];
    }

    public function test_reutilizacion_de_token_devuelve_401_y_no_repite_operacion(): void
    {
        $this->servicio->expects(self::once())->method('crear')->willReturn($this->actividad());
        $token = $this->firmar('POST', '/api/operador/actividades', '{}', 'application/json');
        $this->enviar('POST', '/api/operador/actividades', '{}', token: $token)->assertStatus(201);
        $this->enviar('POST', '/api/operador/actividades', '{}', token: $token)
            ->assertStatus(401)->assertJsonPath('error.codigo', 'identidad_no_autenticada');
        self::assertSame(2, $this->intentosConsumo);
    }

    public function test_fallo_de_almacen_devuelve_503_sin_operar(): void
    {
        $this->fallarAlmacen = true;
        $this->servicio->expects(self::never())->method('crear');
        $this->enviar('POST', '/api/operador/actividades', '{}')->assertStatus(503)
            ->assertJsonPath('error.codigo', 'identidad_no_disponible')
            ->assertDontSee('Fallo privado');
    }

    public function test_configuracion_invalida_devuelve_503_antes_de_consumir(): void
    {
        config()->set('identidad_firmada.secreto', '');
        $this->enviar('POST', '/api/operador/actividades', '{}')->assertStatus(503);
        self::assertSame(0, $this->intentosConsumo);
    }

    #[DataProvider('alteraciones')]
    public function test_rechaza_alteraciones_del_contrato_firmado(array $claims): void
    {
        $this->servicio->expects(self::never())->method('crear');
        $this->enviar('POST', '/api/operador/actividades?a=1&b=2', '{}', claims: $claims)->assertStatus(401);
        self::assertSame(0, $this->intentosConsumo);
    }

    public static function alteraciones(): iterable
    {
        yield [['method' => 'PATCH']];
        yield [['target' => '/api/operador/actividades?b=2&a=1']];
        yield [['content_type' => 'Application/JSON']];
        yield [['body_sha256' => hash('sha256', '{ }')]];
        yield [['iss' => 'otro-emisor']];
        yield [['aud' => 'otro-servicio']];
        yield 'org numerico' => [['org' => 7]];
        yield 'org cero' => [['org' => '0']];
        yield 'org fuera de bigint' => [['org' => '9223372036854775808']];
    }

    public function test_rechaza_firma_incorrecta(): void
    {
        $token = $this->firmar('POST', '/api/operador/actividades', '{}', 'application/json', clave: bin2hex(random_bytes(48)));
        $this->enviar('POST', '/api/operador/actividades', '{}', token: $token)->assertStatus(401);
        self::assertSame(0, $this->intentosConsumo);
    }

    public function test_token_expirado_o_algoritmo_distinto_se_rechazan_antes_de_consumir(): void
    {
        $this->enviar('POST', '/api/operador/actividades', '{}', claims: ['iat' => time() - 60, 'exp' => time() - 30])->assertStatus(401);
        $original = $this->firmar('POST', '/api/operador/actividades', '{}', 'application/json');
        [, $payload] = explode('.', $original);
        $datos = JWT::jsonDecode(JWT::urlsafeB64Decode($payload));
        $otroAlgoritmo = JWT::encode((array) $datos, $this->secreto, 'HS384', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);
        $this->enviar('POST', '/api/operador/actividades', '{}', token: $otroAlgoritmo)->assertStatus(401);
        self::assertSame(0, $this->intentosConsumo);
    }

    #[DataProvider('autorizacionesInvalidas')]
    public function test_rechaza_cabecera_bearer_malformada(string $cabecera): void
    {
        $this->call('POST', '/api/operador/actividades', server: ['HTTP_AUTHORIZATION' => $cabecera], content: '{}')->assertStatus(401);
        self::assertSame(0, $this->intentosConsumo);
    }

    public static function autorizacionesInvalidas(): iterable
    {
        yield ['Basic abc'];
        yield ['Bearer aaa.bbb.ccc, Bearer ddd.eee.fff'];
        yield ['Bearer sin-segmentos'];
    }

    public function test_rechaza_sobrescritura_de_metodo_y_multipart(): void
    {
        // Si el método efectivo no tiene ruta, Laravel rechaza antes del middleware.
        $this->enviar('POST', '/api/operador/actividades', '{"_method":"PATCH"}')->assertStatus(405);
        // Cuando sí encuentra una ruta PATCH, el verificador rechaza el override.
        $this->enviar('POST', '/api/operador/actividades/7', '{"_method":"PATCH"}')->assertStatus(401);
        $this->enviar('POST', '/api/operador/actividades', '{}', 'multipart/form-data; boundary=abc')->assertStatus(401);
        self::assertSame(0, $this->intentosConsumo);
    }

    #[DataProvider('jsonRechazado')]
    public function test_errores_json_se_producen_despues_de_verificar_y_consumir(string $cuerpo, string $tipo, int $estado, string $codigo): void
    {
        $this->servicio->expects(self::never())->method('crear');
        $this->enviar('POST', '/api/operador/actividades', $cuerpo, $tipo)
            ->assertStatus($estado)->assertJsonPath('error.codigo', $codigo);
        self::assertSame(1, $this->intentosConsumo);
    }

    public static function jsonRechazado(): iterable
    {
        yield ['{', 'application/json', 400, 'json_invalido'];
        yield ['[]', 'application/json', 400, 'objeto_json_requerido'];
        yield ['{"a":1,"\u0061":2}', 'application/json', 400, 'claves_json_duplicadas'];
        yield ['{"costo":12.30}', 'application/json', 422, 'numero_json_no_admitido'];
        yield [str_repeat(' ', 65537), 'application/json', 413, 'cuerpo_demasiado_grande'];
        yield ['{}', 'text/plain', 415, 'tipo_contenido_no_admitido'];
    }

    public function test_campos_desconocidos_llegan_al_servicio(): void
    {
        $this->servicio->expects(self::once())->method('crear')
            ->with(self::isInstanceOf(IdentidadVerificada::class), ['operador_id' => '999', 'desconocido' => true])
            ->willThrowException(ValidationException::withMessages(['datos' => 'La creación contiene campos no permitidos.']));
        $this->enviar('POST', '/api/operador/actividades', '{"operador_id":"999","desconocido":true}')
            ->assertStatus(422)->assertJsonPath('error.codigo', 'datos_invalidos');
    }

    public function test_filtros_invalidos_son_json_422_sin_invocar_servicio(): void
    {
        $this->servicio->expects(self::never())->method('listarDelOperador');
        $this->enviar('GET', '/api/operador/actividades?operador_id=999')->assertStatus(422)
            ->assertJsonPath('error.codigo', 'filtros_invalidos');
        self::assertSame(0, $this->selecciones);
    }

    #[DataProvider('fallosServicio')]
    public function test_mapea_excepciones_del_servicio_sin_filtrar_detalles(string $tipo, int $estado, string $codigo): void
    {
        $exception = match ($tipo) {
            'propiedad' => new AuthorizationException('DETALLE_PRIVADO'),
            'ausente' => new ModelNotFoundException('DETALLE_PRIVADO'),
            'conflicto' => new RuntimeException('DETALLE_PRIVADO', 3001),
            default => new RuntimeException('DETALLE_PRIVADO', 999),
        };
        $this->servicio->expects(self::once())->method('actualizar')->willThrowException($exception);
        $this->enviar('PATCH', '/api/operador/actividades/7', '{}')->assertStatus($estado)
            ->assertJsonPath('error.codigo', $codigo)->assertDontSee('DETALLE_PRIVADO');
    }

    public static function fallosServicio(): iterable
    {
        yield ['propiedad', 403, 'operacion_no_autorizada'];
        yield ['ausente', 404, 'actividad_no_encontrada'];
        yield ['conflicto', 409, 'conflicto_concurrente'];
        yield ['operativo', 500, 'error_interno'];
    }

    public function test_opciones_destinos_utilizan_operador_del_jwt(): void
    {
        $this->enviar(
            'GET',
            '/api/operador/actividades/destinos'
        )
            ->assertOk()
            ->assertJsonPath('data.0.id', '9')
            ->assertJsonPath('data.0.nombre', 'Destino propio')
            ->assertJsonPath('data.0.estado', 'inactivo')
            ->assertJsonMissingPath('data.0.operador_id');

        self::assertSame(1, $this->intentosConsumo);
        self::assertSame(1, $this->selecciones);

        [$sql, $bindings] = $this->consultas[0];

        self::assertStringContainsString(
            '"operador_id"',
            $sql
        );

        self::assertContains('42', $bindings);
        self::assertNotContains('999', $bindings);
    }

    public function test_opciones_categorias_devuelven_json(): void
    {
        $this->enviar(
            'GET',
            '/api/operador/actividades/categorias'
        )
            ->assertOk()
            ->assertExactJson([
                'data' => [],
            ]);

        self::assertSame(1, $this->intentosConsumo);
        self::assertSame(1, $this->selecciones);

        [$sql] = $this->consultas[0];

        self::assertStringContainsString(
            '"categorias_interes"',
            $sql
        );
    }

    public function test_opciones_rechazan_operador_inactivo(): void
    {
        foreach ([
            '/api/operador/actividades/destinos',
            '/api/operador/actividades/categorias',
        ] as $uri) {
            $this->enviar(
                'GET',
                $uri,
                claims: ['estado' => 'inactivo']
            )->assertStatus(403);
        }

        self::assertSame(2, $this->intentosConsumo);
        self::assertSame(0, $this->selecciones);
    }

    public function test_opciones_destinos_excluyen_registros_ajenos(): void
    {
        $this->destinosSimulados = [
            (object) [
                'id' => 9,
                'nombre' => 'Destino A',
                'estado' => 'activo',
                'operador_id' => 42,
            ],
            (object) [
                'id' => 10,
                'nombre' => 'Destino B',
                'estado' => 'inactivo',
                'operador_id' => 42,
            ],
            (object) [
                'id' => 99,
                'nombre' => 'Destino ajeno',
                'estado' => 'activo',
                'operador_id' => 999,
            ],
        ];

        $this->enviar('GET', '/api/operador/actividades/destinos')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', '9')
            ->assertJsonPath('data.1.id', '10')
            ->assertJsonMissing(['id' => '99'])
            ->assertJsonMissingPath('data.0.operador_id');

        self::assertSame(1, $this->selecciones);

        [$sql, $bindings] = $this->consultas[0];

        self::assertStringContainsString('"operador_id"', $sql);
        self::assertContains('42', $bindings);
        self::assertNotContains('999', $bindings);
    }

    public function test_opciones_categorias_devuelven_varios_registros(): void
    {
        $this->categoriasSimuladas = [
            (object) ['id' => 3, 'nombre' => 'Cultura'],
            (object) ['id' => 5, 'nombre' => 'Naturaleza'],
        ];

        $this->enviar('GET', '/api/operador/actividades/categorias')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    ['id' => '3', 'nombre' => 'Cultura'],
                    ['id' => '5', 'nombre' => 'Naturaleza'],
                ],
            ]);

        self::assertSame(1, $this->selecciones);
    }

    private function enviar(string $metodo, string $uri, string $cuerpo = '', string $tipo = 'application/json', array $claims = [], ?string $token = null)
    {
        return $this->call($metodo, $uri, server: [
            'CONTENT_TYPE' => $tipo, 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.($token ?? $this->firmar($metodo, $uri, $cuerpo, $tipo, $claims)),
        ], content: $cuerpo);
    }

    private function firmar(string $metodo, string $uri, string $cuerpo, string $tipo, array $claims = [], ?string $clave = null): string
    {
        $ahora = time();

        return JWT::encode(array_replace([
            'ver' => 1, 'iss' => 'tourismcloud-monolito', 'aud' => 'tourismcloud-catalogo',
            'sub' => '42', 'rol' => 'operador_turistico', 'estado' => 'activo', 'org' => '1',
            'iat' => $ahora, 'exp' => $ahora + 30, 'jti' => bin2hex(random_bytes(16)),
            'method' => $metodo, 'target' => $uri, 'content_type' => $tipo, 'body_sha256' => hash('sha256', $cuerpo),
        ], $claims), $clave ?? $this->secreto, 'HS256', 'catalogo-v1', ['typ' => 'tourismcloud-admin+jwt']);
    }

    private function actividad(): Actividad
    {
        $actividad = new Actividad;
        $actividad->setRawAttributes(['id' => 7, 'destino_id' => 9, 'nombre' => 'Paseo', 'costo' => '12.30', 'estado' => 'activo']);
        $destino = new Destino;
        $destino->setRawAttributes(['id' => 9, 'nombre' => 'Destino propio', 'estado' => 'activo', 'operador_id' => 42]);
        $categoria = new CategoriaInteres;
        $categoria->setRawAttributes(['id' => 3, 'nombre' => 'Cultura']);
        $actividad->setRelation('destino', $destino);
        $actividad->setRelation('categorias', new Collection([$categoria]));

        return $actividad;
    }
}
