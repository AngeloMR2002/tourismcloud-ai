<?php

namespace Tests\Unit;

use App\Auth\IdentidadVerificada;
use App\Modules\Actividades\Models\Actividad;
use App\Modules\Actividades\Services\ActividadService;
use App\Modules\Actividades\Services\AutorizacionActividad;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Container;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\Query\Processors\PostgresProcessor;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\DateFactory;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use Illuminate\Validation\ValidationException;
use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Ejecuta el servicio real y Eloquent con todas las operaciones de conexión
 * interceptadas. No arranca Laravel ni abre PDO. No demuestra bloqueos ni
 * rollback reales de PostgreSQL: comprueba SQL generado y flujo del servicio.
 */
#[AllowMockObjectsWithoutExpectations]
final class ActividadServiceTest extends TestCase
{
    private ActividadService $servicio;
    private IdentidadVerificada $identidad;
    private PostgresConnection $conexion;
    private Dispatcher $eventos;
    private mixed $aplicacionAnterior;
    private mixed $eventosAnteriores;
    private ?ConnectionResolverInterface $resolverAnterior;
    private array $lecturas = [];
    private array $registro = [];
    private int $nivel = 0;
    private ?Throwable $falloEscritura = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->aplicacionAnterior = Facade::getFacadeApplication();
        $this->resolverAnterior = Model::getConnectionResolver();
        $this->eventosAnteriores = Model::getEventDispatcher();
        $contenedor = new Container;
        $contenedor->instance('translator', new Translator(new ArrayLoader, 'es'));
        $contenedor->instance('validator', new Factory($contenedor->make('translator'), $contenedor));
        $contenedor->instance('date', new DateFactory);
        $contenedor->instance('filesystem', new class {
            public function disk(...$argumentos): never
            {
                throw new LogicException('Acceso a archivos prohibido en esta suite.');
            }
        });
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($contenedor);
        $this->eventos = new Dispatcher($contenedor);
        Model::setEventDispatcher($this->eventos);

        $this->conexion = $this->getMockBuilder(PostgresConnection::class)
            ->setConstructorArgs([static fn () => throw new LogicException('PDO prohibido en esta suite.')])
            ->onlyMethods(['select', 'insert', 'update', 'delete', 'transaction', 'transactionLevel'])
            ->getMock();
        $this->conexion->method('transactionLevel')->willReturnCallback(fn (): int => $this->nivel);
        $this->conexion->method('transaction')->willReturnCallback(function ($callback, $intentos = 1): mixed {
            self::assertSame(1, $intentos);
            $this->registro[] = ['begin'];
            $this->nivel++;
            try {
                $resultado = $callback($this->conexion);
                $this->registro[] = ['commit'];

                return $resultado;
            } catch (Throwable $exception) {
                $this->registro[] = ['rollback'];
                throw $exception;
            } finally {
                $this->nivel--;
            }
        });
        $this->conexion->method('select')->willReturnCallback(function ($sql, $bindings = [], $read = true): array {
            $this->registro[] = ['select', $sql, $bindings, $read];
            self::assertNotEmpty($this->lecturas, 'Selección inesperada: '.$sql);
            [$fragmento, $filas] = array_shift($this->lecturas);
            self::assertStringContainsString($fragmento, $sql);

            return array_map(static fn (array $fila): object => (object) $fila, $filas);
        });
        foreach (['insert', 'update', 'delete'] as $operacion) {
            $this->conexion->method($operacion)->willReturnCallback(function ($sql, $bindings = []) use ($operacion): mixed {
                $this->registro[] = [$operacion, $sql, $bindings];
                if ($this->falloEscritura !== null) {
                    throw $this->falloEscritura;
                }

                return $operacion === 'insert' ? true : 1;
            });
        }
        $procesador = $this->getMockBuilder(PostgresProcessor::class)
            ->onlyMethods(['processInsertGetId'])->getMock();
        $procesador->method('processInsertGetId')->willReturnCallback(function ($query, $sql, $bindings): int {
            $this->registro[] = ['insert', $sql, $bindings];
            if ($this->falloEscritura !== null) {
                throw $this->falloEscritura;
            }

            return 7;
        });
        $this->conexion->setPostProcessor($procesador);
        $gestor = $this->createMock(DatabaseManager::class);
        $gestor->method('connection')->with('pgsql')->willReturn($this->conexion);
        $contenedor->instance('db', $gestor);
        $resolver = $this->createMock(ConnectionResolverInterface::class);
        $resolver->method('connection')->willReturnCallback(function ($nombre = null): PostgresConnection {
            self::assertContains($nombre, ['pgsql', null]);

            return $this->conexion;
        });
        $resolver->method('getDefaultConnection')->willReturn('pgsql');
        Model::setConnectionResolver($resolver);
        $this->servicio = new ActividadService(new AutorizacionActividad);
        $this->identidad = new IdentidadVerificada('42', 'operador_turistico', 'activo');
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($this->aplicacionAnterior);
        $this->resolverAnterior === null ? Model::unsetConnectionResolver() : Model::setConnectionResolver($this->resolverAnterior);
        $this->eventosAnteriores === null ? Model::unsetEventDispatcher() : Model::setEventDispatcher($this->eventosAnteriores);
        parent::tearDown();
    }

    #[DataProvider('operaciones')]
    public function test_rechaza_operador_inactivo_antes_de_acceder_a_conexion(string $metodo): void
    {
        $this->identidad = new IdentidadVerificada('42', 'operador_turistico', 'inactivo');
        $this->capturar(AuthorizationException::class, fn () => $this->invocar($metodo));
        self::assertSame([], $this->registro);
    }

    public static function operaciones(): iterable
    {
        foreach (['crear', 'actualizar', 'eliminar', 'toggleEstado', 'listarDelOperador'] as $metodo) {
            yield [$metodo];
        }
    }

    #[DataProvider('datosInvalidos')]
    public function test_validacion_ocurre_antes_de_la_transaccion(array $cambios): void
    {
        $this->capturar(ValidationException::class, fn () => $this->servicio->crear($this->identidad, array_replace($this->datos(), $cambios)));
        self::assertSame([], $this->registro);
    }

    public static function datosInvalidos(): iterable
    {
        foreach ([['costo' => 12.30], ['costo' => '12.345'], ['costo' => '1e2'], ['costo' => '01'],
            ['costo' => '100000000'], ['costo' => null], ['destino_id' => '9223372036854775808'],
            ['destino_id' => 1.0], ['categorias' => ['1', 1]], ['categorias' => (object) []],
            ['categorias' => [true]], ['latitud' => '1'], ['latitud' => null, 'longitud' => '1'],
            ['latitud' => '', 'longitud' => '1'], ['latitud' => '91', 'longitud' => '1'],
            ['latitud' => INF, 'longitud' => 1], ['duracion_estimada_min' => true],
            ['nombre' => str_repeat('x', 151)], ['estado' => 'otro'], ['imagen_portada' => 'archivo'],
            ['operador_id' => 42], ['id' => 1], ['deleted_at' => null]] as $datos) {
            yield [$datos];
        }
    }

    public function test_crear_normaliza_importe_bloquea_destino_y_conserva_portada_nula(): void
    {
        $this->lecturas = [['from "destinos"', [$this->destino()]], ['from "actividad_categoria"', []]];
        $actividad = $this->servicio->crear($this->identidad, $this->datos() + ['latitud' => null, 'longitud' => null]);
        self::assertTrue($actividad->exists);
        self::assertSame('12.30', $actividad->costo);
        self::assertNull($actividad->imagen_portada);
        self::assertSame('42', (string) $actividad->destino->operador_id);
        self::assertStringContainsString('for update', $this->registro[1][1]);
        self::assertSame(['commit'], end($this->registro));
        self::assertSame([], $this->lecturas);
    }

    public function test_crear_bloquea_categorias_y_sincroniza_dentro_de_la_transaccion(): void
    {
        $this->lecturas = [
            ['from "destinos"', [$this->destino()]],
            ['from "categorias_interes"', [['id' => 2], ['id' => 10]]],
            ['from "actividad_categoria"', []],
        ];
        $this->servicio->crear($this->identidad, $this->datos() + ['categorias' => ['10', '2']]);
        self::assertStringContainsString('order by "id" asc for share', $this->registro[2][1]);
        $escrituras = $this->escrituras();
        self::assertCount(3, $escrituras);
        self::assertStringContainsString('"actividades"', $escrituras[0][1]);
        self::assertStringContainsString('"actividad_categoria"', $escrituras[1][1]);
        self::assertStringContainsString('"actividad_categoria"', $escrituras[2][1]);
        self::assertSame(['commit'], end($this->registro));
    }

    public function test_crear_rechaza_categoria_inexistente_antes_de_insertar(): void
    {
        $this->lecturas = [
            ['from "destinos"', [$this->destino()]],
            ['from "categorias_interes"', []],
        ];
        $exception = $this->capturar(ValidationException::class, fn () =>
            $this->servicio->crear($this->identidad, $this->datos() + ['categorias' => ['2']]));
        self::assertArrayHasKey('categorias', $exception->errors());
        self::assertSame([], $this->escrituras());
        self::assertSame(['rollback'], end($this->registro));
    }

    public function test_creacion_cancelada_por_evento_debe_abortar_sin_sincronizar(): void
    {
        $this->lecturas = [['from "destinos"', [$this->destino()]], ['from "actividad_categoria"', []]];
        $this->eventos->listen('eloquent.creating: '.Actividad::class, static fn () => false);
        $this->capturar(LogicException::class, fn () => $this->servicio->crear($this->identidad, $this->datos()));
        self::assertCount(1, $this->lecturas, 'No debe sincronizar categorías de una actividad no persistida.');
        self::assertSame([], $this->escrituras());
        self::assertSame(['rollback'], end($this->registro));
    }

    #[DataProvider('destinosNoSeleccionables')]
    public function test_crear_rechaza_destino_inexistente_ajeno_o_inactivo(array $filas, string $excepcion): void
    {
        $this->lecturas = [['from "destinos"', $filas]];
        $this->capturar($excepcion, fn () => $this->servicio->crear($this->identidad, $this->datos()));
        self::assertSame(['rollback'], end($this->registro));
        self::assertSame([], $this->escrituras());
    }

    public static function destinosNoSeleccionables(): iterable
    {
        yield [[], ValidationException::class];
        yield [[['id' => 9, 'operador_id' => 99, 'estado' => 'activo']], AuthorizationException::class];
        yield [[['id' => 9, 'operador_id' => null, 'estado' => 'activo']], AuthorizationException::class];
        yield [[['id' => 9, 'operador_id' => 42, 'estado' => 'inactivo']], ValidationException::class];
    }

    #[DataProvider('escriturasExistentes')]
    public function test_rechaza_transaccion_exterior(string $metodo): void
    {
        $this->nivel = 1;
        $this->capturar(LogicException::class, fn () => $this->invocar($metodo));
        self::assertSame([], $this->registro);
    }

    public static function escriturasExistentes(): iterable
    {
        yield ['actualizar'];
        yield ['eliminar'];
        yield ['toggleEstado'];
    }

    #[DataProvider('escriturasExistentes')]
    public function test_actividad_inexistente_no_inicia_transaccion(string $metodo): void
    {
        $this->lecturas = [['from "actividades"', []]];
        $this->capturar(ModelNotFoundException::class, fn () => $this->invocar($metodo));
        self::assertCount(1, $this->registro);
        self::assertFalse($this->registro[0][3], 'La lectura preliminar debe usar escritura.');
    }

    #[DataProvider('escriturasExistentes')]
    public function test_detecta_destino_cambiado_sin_adquirir_nuevos_bloqueos(string $metodo): void
    {
        $this->prepararExistente(['destino_id' => 10]);
        $exception = $this->capturar(RuntimeException::class, fn () => $this->invocar($metodo));
        self::assertSame(3001, $exception->getCode());
        self::assertSame(['rollback'], end($this->registro));
        self::assertSame([], $this->escrituras());
        self::assertCount(5, $this->registro);
    }

    #[DataProvider('escriturasExistentes')]
    public function test_rechaza_actividad_eliminada_logicamente(string $metodo): void
    {
        $this->prepararExistente(['deleted_at' => '2026-01-01 00:00:00']);
        $this->capturar(ModelNotFoundException::class, fn () => $this->invocar($metodo));
        self::assertSame([], $this->escrituras());
    }

    #[DataProvider('escriturasExistentes')]
    public function test_rechaza_propiedad_ajena_bajo_bloqueos(string $metodo): void
    {
        $this->prepararExistente(destino: ['operador_id' => 99]);
        $this->capturar(AuthorizationException::class, fn () => $this->invocar($metodo));
        self::assertStringContainsString('for update', $this->registro[2][1]);
        self::assertStringContainsString('for update', $this->registro[3][1]);
        self::assertSame([], $this->escrituras());
    }

    public function test_actualizar_ordena_destinos_y_categorias_sin_perder_precision(): void
    {
        $this->lecturas = [
            ['from "actividades"', [['destino_id' => '9223372036854775807']]],
            ['from "destinos"', [$this->destino(['id' => '9'])]],
            ['from "destinos"', [$this->destino(['id' => '9223372036854775807', 'estado' => 'inactivo'])]],
            ['from "actividades"', [$this->fila(['destino_id' => '9223372036854775807'])]],
            ['from "categorias_interes"', [['id' => '2']]],
            ['from "categorias_interes"', [['id' => '10']]],
            ['from "actividad_categoria"', []],
        ];
        $actual = $this->servicio->actualizar($this->identidad, $this->objetivo(), [
            'destino_id' => '9', 'categorias' => ['10', '2'], 'costo' => '99999999.99',
        ]);
        self::assertSame('99999999.99', $actual->costo);
        self::assertSame('conservar.jpg', $actual->imagen_portada);
        self::assertSame(['9'], $this->registro[2][2]);
        self::assertSame(['9223372036854775807'], $this->registro[3][2]);
        self::assertSame(['2'], $this->registro[5][2]);
        self::assertSame(['10'], $this->registro[6][2]);
        self::assertStringContainsString('for share', $this->registro[5][1]);
        self::assertSame([], $this->lecturas);
    }

    #[DataProvider('destinosDeCambio')]
    public function test_actualizar_valida_nuevo_destino_bajo_bloqueos(array $filas, string $clase): void
    {
        $this->lecturas = [
            ['from "actividades"', [['destino_id' => 9]]],
            ['from "destinos"', [$this->destino()]],
            ['from "destinos"', $filas],
            ['from "actividades"', [$this->fila()]],
        ];
        $this->capturar($clase, fn () => $this->servicio->actualizar($this->identidad, $this->objetivo(), ['destino_id' => '10']));
        self::assertSame([], $this->escrituras());
        self::assertSame(['rollback'], end($this->registro));
    }

    public static function destinosDeCambio(): iterable
    {
        yield [[], ValidationException::class];
        yield [[['id' => 10, 'operador_id' => 99, 'estado' => 'activo']], AuthorizationException::class];
        yield [[['id' => 10, 'operador_id' => 42, 'estado' => 'inactivo']], ValidationException::class];
    }

    #[DataProvider('escriturasExistentes')]
    public function test_destino_actual_ausente_es_error_de_integridad(string $metodo): void
    {
        $this->prepararExistente();
        $this->lecturas[1][1] = [];
        $this->capturar(LogicException::class, fn () => $this->invocar($metodo));
        self::assertSame([], $this->escrituras());
    }

    public function test_categoria_inexistente_en_actualizacion_aborta_antes_de_escribir(): void
    {
        $this->prepararExistente();
        $this->lecturas[] = ['from "categorias_interes"', []];
        $this->capturar(ValidationException::class, fn () =>
            $this->servicio->actualizar($this->identidad, $this->objetivo(), ['categorias' => ['2']]));
        self::assertSame([], $this->escrituras());
    }

    #[DataProvider('categoriasVacias')]
    public function test_actualizar_categorias_omitidas_nulas_o_vacias_vacia_pivote(array $datos): void
    {
        $this->prepararExistente(destino: ['estado' => 'inactivo']);
        $this->lecturas[] = ['from "actividad_categoria"', [['actividad_id' => 7, 'categoria_id' => 3]]];
        $actual = $this->servicio->actualizar($this->identidad, $this->objetivo(), $datos);
        self::assertSame('Paseo original', $actual->nombre);
        self::assertSame('conservar.jpg', $actual->imagen_portada);
        $borrados = array_values(array_filter($this->escrituras(), fn ($fila) => $fila[0] === 'delete'));
        self::assertCount(1, $borrados);
        self::assertStringContainsString('"actividad_categoria"', $borrados[0][1]);
    }

    public static function categoriasVacias(): iterable
    {
        yield [[]];
        yield [['categorias' => null]];
        yield [['categorias' => []]];
    }

    public function test_eliminar_solo_genera_actualizacion_de_soft_delete(): void
    {
        $this->prepararExistente(destino: ['estado' => 'inactivo']);
        $this->servicio->eliminar($this->identidad, $this->objetivo());
        $escrituras = $this->escrituras();
        self::assertCount(1, $escrituras);
        self::assertSame('update', $escrituras[0][0]);
        self::assertStringContainsString('"deleted_at"', $escrituras[0][1]);
        self::assertStringNotContainsString('"estado"', $escrituras[0][1]);
        self::assertSame(['commit'], end($this->registro));
    }

    #[DataProvider('estados')]
    public function test_toggle_solo_cambia_estado_segun_modelo_bloqueado(string $anterior, string $nuevo): void
    {
        $this->prepararExistente(['estado' => $anterior], ['estado' => 'inactivo']);
        $actual = $this->servicio->toggleEstado($this->identidad, $this->objetivo());
        self::assertSame($nuevo, $actual->estado);
        self::assertSame('conservar.jpg', $actual->imagen_portada);
        $escrituras = $this->escrituras();
        self::assertCount(1, $escrituras);
        self::assertStringContainsString('"estado"', $escrituras[0][1]);
        self::assertStringNotContainsString('"destino_id" =', $escrituras[0][1]);
    }

    public static function estados(): iterable
    {
        yield ['activo', 'inactivo'];
        yield ['inactivo', 'activo'];
    }

    public function test_toggle_rechaza_estado_inconsistente(): void
    {
        $this->prepararExistente(['estado' => 'desconocido']);
        $this->capturar(LogicException::class, fn () => $this->servicio->toggleEstado($this->identidad, $this->objetivo()));
        self::assertSame([], $this->escrituras());
    }

    #[DataProvider('eventosCancelados')]
    public function test_cancelacion_por_evento_debe_abortar_la_operacion(string $metodo, string $evento): void
    {
        $this->prepararExistente();
        $this->eventos->listen('eloquent.'.$evento.': '.Actividad::class, static fn () => false);
        // Si actualizar() ignora false, intentará sincronizar y el test fallará
        // por ausencia de excepción de dominio o por operación inesperada.
        $this->lecturas[] = ['from "actividad_categoria"', []];
        $this->capturar(LogicException::class, fn () => $this->invocar($metodo));
        self::assertSame(['rollback'], end($this->registro));
        self::assertSame([], $this->escrituras());
    }

    public static function eventosCancelados(): iterable
    {
        yield ['eliminar', 'deleting'];
        yield ['toggleEstado', 'updating'];
        yield ['actualizar', 'updating'];
    }

    public function test_fallo_operativo_se_propaga_sin_convertirse_a_validacion(): void
    {
        $this->prepararExistente();
        $this->falloEscritura = new RuntimeException('Fallo simulado de conexión.');
        $exception = $this->capturar(RuntimeException::class, fn () => $this->servicio->toggleEstado($this->identidad, $this->objetivo()));
        self::assertSame($this->falloEscritura, $exception);
        self::assertSame(['rollback'], end($this->registro));
    }

    public function test_listado_restringe_propietario_sin_filtrar_destinos_inactivos(): void
    {
        $this->lecturas = [
            ['count(*)', [['aggregate' => 1]]],
            ['from "actividades"', [$this->fila(['estado' => 'inactivo'])]],
            ['from "destinos"', [$this->destino(['estado' => 'inactivo'])]],
        ];
        $listado = $this->servicio->listarDelOperador($this->identidad, ['buscar' => 'Paseo', 'estado' => 'inactivo']);
        self::assertSame(15, $listado->perPage());
        self::assertSame(1, $listado->total());
        self::assertSame('inactivo', $listado->items()[0]->destino->estado);
        [$tipo, $sql, $bindings] = $this->registro[1];
        self::assertStringContainsString('"destinos"."operador_id"', $sql);
        self::assertStringContainsString('"actividades"."deleted_at" is null', $sql);
        self::assertStringContainsString('order by "updated_at" desc', $sql);
        self::assertStringContainsString('limit 15', $sql);
        self::assertContains('42', $bindings);
        self::assertContains('%Paseo%', $bindings);
        self::assertNotContains('activo', $bindings);
        self::assertSame([], $this->escrituras());
    }

    private function prepararExistente(array $actividad = [], array $destino = []): void
    {
        $this->lecturas = [
            ['from "actividades"', [['destino_id' => 9]]],
            ['from "destinos"', [$this->destino($destino)]],
            ['from "actividades"', [$this->fila($actividad)]],
        ];
    }

    private function fila(array $cambios = []): array
    {
        return array_replace(['id' => 7, 'destino_id' => 9, 'nombre' => 'Paseo original', 'costo' => '12.30',
            'estado' => 'activo', 'imagen_portada' => 'conservar.jpg', 'deleted_at' => null], $cambios);
    }

    private function destino(array $cambios = []): array
    {
        return array_replace(['id' => 9, 'operador_id' => 42, 'estado' => 'activo'], $cambios);
    }

    private function datos(): array
    {
        return ['destino_id' => '9', 'nombre' => 'Paseo', 'costo' => '12.3', 'estado' => 'activo'];
    }

    private function objetivo(): Actividad
    {
        $modelo = new Actividad;
        // Todos los atributos salvo la PK son deliberadamente obsoletos.
        $modelo->setRawAttributes(['id' => 7, 'destino_id' => 999, 'estado' => 'obsoleto']);

        return $modelo;
    }

    private function invocar(string $metodo): mixed
    {
        return match ($metodo) {
            'crear' => $this->servicio->crear($this->identidad, $this->datos()),
            'actualizar' => $this->servicio->actualizar($this->identidad, $this->objetivo(), ['nombre' => 'Nuevo nombre']),
            'listarDelOperador' => $this->servicio->listarDelOperador($this->identidad),
            default => $this->servicio->{$metodo}($this->identidad, $this->objetivo()),
        };
    }

    private function escrituras(): array
    {
        return array_values(array_filter($this->registro, static fn ($fila) => in_array($fila[0], ['insert', 'update', 'delete'], true)));
    }

    private function capturar(string $clase, callable $operacion): Throwable
    {
        try {
            $operacion();
        } catch (Throwable $exception) {
            self::assertInstanceOf($clase, $exception);

            return $exception;
        }
        self::fail('La operación debía lanzar '.$clase.'.');
    }
}
