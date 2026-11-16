<?php

namespace Tests\Unit;

use App\Auth\IdentidadVerificada;
use App\Http\ExtractorJsonAdministrativo;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\Actividades\Controllers\OperadorActividadController;
use App\Modules\Actividades\Http\Requests\FiltroOperadorActividadRequest;
use App\Modules\Actividades\Models\Actividad;
use App\Modules\Actividades\Services\ActividadService;
use App\Modules\Actividades\Services\AutorizacionActividad;
use App\Modules\Atractivos\Models\CategoriaInteres;
use App\Modules\Destinos\Models\Destino;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Container;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\PostgresConnection;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** No arranca Laravel. Toda selección SQL se intercepta antes de acceder a PDO. */
#[AllowMockObjectsWithoutExpectations]
final class OperadorActividadControllerTest extends TestCase
{
    private ActividadService&MockObject $servicio;
    private OperadorActividadController $controlador;
    private IdentidadVerificada $identidad;
    private ?ConnectionResolverInterface $resolverAnterior;
    private PostgresConnection&MockObject $conexion;
    private array $selecciones = [];
    private bool $detalleDisponible = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->identidad = new IdentidadVerificada('42', 'operador_turistico', 'activo');
        $this->servicio = $this->createMock(ActividadService::class);
        $this->controlador = new OperadorActividadController(
            $this->servicio, new AutorizacionActividad, new ExtractorJsonAdministrativo,
        );

        $this->resolverAnterior = Model::getConnectionResolver();
        $this->conexion = $this->getMockBuilder(PostgresConnection::class)
            ->setConstructorArgs([static fn () => throw new RuntimeException('PDO prohibido en pruebas unitarias.')])
            ->onlyMethods(['select', 'selectFromWriteConnection'])
            ->getMock();
        $this->conexion->method('selectFromWriteConnection')->willReturnCallback(
            function (string $sql, array $bindings): array {
                $this->selecciones[] = [$sql, $bindings, 'escritura'];

                return [(object) ['id' => 7, 'destino_id' => 9, 'estado' => 'activo']];
            },
        );
        $this->conexion->method('select')->willReturnCallback(
            function (string $sql, array $bindings, bool $useReadPdo = true): array {
                $this->selecciones[] = [$sql, $bindings, $useReadPdo ? 'lectura' : 'escritura'];

                if (! $useReadPdo) {
                    return [(object) ['id' => 7, 'destino_id' => 9, 'estado' => 'activo']];
                }

                if ($this->detalleDisponible) {
                    if (str_contains($sql, 'from "actividades"')) {
                        return [(object) ['id' => 7, 'destino_id' => 9, 'nombre' => 'Paseo', 'costo' => '12.30', 'estado' => 'inactivo']];
                    }
                    if (str_contains($sql, 'from "destinos"')) {
                        return [(object) ['id' => 9, 'nombre' => 'Destino propio', 'estado' => 'inactivo', 'operador_id' => 42]];
                    }
                    if (str_contains($sql, 'from "categorias_interes"')) {
                        return [];
                    }
                    throw new RuntimeException('Selección inesperada en la simulación.');
                }

                // El detalle se simula vacío; nunca se consulta una base real.
                return [];
            },
        );
        $resolver = $this->createMock(ConnectionResolverInterface::class);
        $resolver->method('connection')->willReturn($this->conexion);
        $resolver->method('getDefaultConnection')->willReturn('pgsql');
        Model::setConnectionResolver($resolver);
    }

    protected function tearDown(): void
    {
        if ($this->resolverAnterior === null) {
            Model::unsetConnectionResolver();
        } else {
            Model::setConnectionResolver($this->resolverAnterior);
        }
        parent::tearDown();
    }

    #[DataProvider('identidadesNoVerificadas')]
    public function test_no_acepta_identidad_del_cliente(mixed $atributo): void
    {
        $request = $this->peticion('{"identificador":"42","rol":"operador_turistico"}');
        $request->attributes->set(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD, $atributo);
        $request->query->set('operador_id', '42');
        $this->servicio->expects(self::never())->method('crear');

        $respuesta = $this->controlador->store($request);

        $this->error($respuesta, 401, 'identidad_no_autenticada');
        self::assertSame('Bearer', $respuesta->headers->get('WWW-Authenticate'));
        self::assertSame([], $this->selecciones);
    }

    public static function identidadesNoVerificadas(): iterable
    {
        yield [null];
        yield [['identificador' => '42', 'rol' => 'operador_turistico', 'estado' => 'activo']];
        yield [(object) ['identificador' => '42', 'rol' => 'operador_turistico', 'estado' => 'activo']];
        yield ['42'];
    }

    #[DataProvider('operadoresNoAutorizados')]
    public function test_rechaza_rol_estado_o_identificador_invalidos(string $id, string $rol, string $estado): void
    {
        $request = $this->peticion('{}');
        $request->attributes->set(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD, new IdentidadVerificada($id, $rol, $estado));
        $this->servicio->expects(self::never())->method('crear');
        $this->error($this->controlador->store($request), 403, 'operacion_no_autorizada');
    }

    public static function operadoresNoAutorizados(): iterable
    {
        yield ['42', 'administrador', 'activo'];
        yield ['42', 'operador_turistico', 'inactivo'];
        yield ['0', 'operador_turistico', 'activo'];
    }

    public function test_creacion_preserva_cuerpo_original_y_campos_desconocidos(): void
    {
        $request = $this->peticion('{"nombre":"  Paseo  ","costo":"12.30","categorias":[],"desconocido":true}');
        $request->request->set('nombre', 'Otro nombre');
        $request->query->set('operador_id', '999');
        $this->servicio->expects(self::once())->method('crear')
            ->with(self::identicalTo($this->identidad), [
                'nombre' => '  Paseo  ', 'costo' => '12.30', 'categorias' => [], 'desconocido' => true,
            ])->willReturn($this->actividad());

        $respuesta = $this->controlador->store($request);
        self::assertSame(201, $respuesta->getStatusCode());
        $datos = json_decode($respuesta->getContent(), true, flags: JSON_THROW_ON_ERROR)['data'];
        self::assertSame('12.30', $datos['costo']);
        self::assertSame('7', $datos['id']);
        self::assertSame(['id' => '9', 'nombre' => 'Destino propio', 'estado' => 'inactivo'], $datos['destino']);
        self::assertSame([['id' => '3', 'nombre' => 'Cultura']], $datos['categorias']);
        self::assertArrayNotHasKey('operador_id', $datos['destino']);
        self::assertArrayNotHasKey('secreto', $datos);
        self::assertSame([], $this->selecciones);
    }

    #[DataProvider('cuerposInvalidos')]
    public function test_conserva_errores_del_extractor(string $cuerpo, string $tipo, int $estado, string $codigo): void
    {
        $this->servicio->expects(self::never())->method('crear');
        $respuesta = $this->controlador->store($this->peticion($cuerpo, $tipo));
        $this->error($respuesta, $estado, $codigo);
        self::assertSame([], $this->selecciones);
    }

    public static function cuerposInvalidos(): iterable
    {
        yield ['{', 'application/json', 400, 'json_invalido'];
        yield ['[]', 'application/json', 400, 'objeto_json_requerido'];
        yield ['{"a":1,"\u0061":2}', 'application/json', 400, 'claves_json_duplicadas'];
        yield ['{"costo":12.30}', 'application/json', 422, 'numero_json_no_admitido'];
        yield ['{}', 'text/plain', 415, 'tipo_contenido_no_admitido'];
        yield [str_repeat(' ', 65537), 'application/json', 413, 'cuerpo_demasiado_grande'];
    }

    #[DataProvider('excepcionesServicio')]
    public function test_mapea_errores_sin_exponer_detalles(\Throwable $exception, int $estado, string $codigo): void
    {
        $this->servicio->expects(self::once())->method('crear')->willThrowException($exception);
        $respuesta = $this->controlador->store($this->peticion('{}'));
        $this->error($respuesta, $estado, $codigo);
        self::assertStringNotContainsString('DETALLE_PRIVADO', $respuesta->getContent());
    }

    public static function excepcionesServicio(): iterable
    {
        yield [new AuthorizationException('DETALLE_PRIVADO'), 403, 'operacion_no_autorizada'];
        yield [new ModelNotFoundException('DETALLE_PRIVADO'), 404, 'actividad_no_encontrada'];
        yield [new RuntimeException('DETALLE_PRIVADO', 3001), 409, 'conflicto_concurrente'];
        yield [new RuntimeException('DETALLE_PRIVADO', 3002), 500, 'error_interno'];
        yield [new \LogicException('DETALLE_PRIVADO', 3001), 500, 'error_interno'];
        yield [new class('DETALLE_PRIVADO', 3001) extends RuntimeException {}, 500, 'error_interno'];
        yield [new QueryException('pgsql', 'DETALLE_PRIVADO', [], new RuntimeException('DETALLE_PRIVADO', 3001)), 500, 'error_interno'];
        yield [new \Error('DETALLE_PRIVADO'), 500, 'error_interno'];
    }

    public function test_errores_de_validacion_del_servicio_son_422(): void
    {
        $validador = (new Factory(new Translator(new ArrayLoader, 'es')))->make([], []);
        $validador->errors()->add('destino_id', 'El destino seleccionado no existe.');
        $this->servicio->method('crear')->willThrowException(new ValidationException($validador));
        $respuesta = $this->controlador->store($this->peticion('{}'));
        $this->error($respuesta, 422, 'datos_invalidos');
        self::assertSame(['destino_id' => ['El destino seleccionado no existe.']],
            json_decode($respuesta->getContent(), true)['error']['campos']);
    }

    public function test_detalle_utiliza_consulta_restringida_y_no_visibilidad_publica(): void
    {
        $this->error($this->controlador->show($this->peticion(), '9223372036854775807'), 404, 'actividad_no_encontrada');
        self::assertCount(1, $this->selecciones);
        [$sql, $bindings] = $this->selecciones[0];
        self::assertStringContainsString('exists', $sql);
        self::assertStringContainsString('"destinos"."operador_id"', $sql);
        self::assertStringContainsString('"actividades"."deleted_at" is null', $sql);
        self::assertContains('42', $bindings);
        self::assertContains('9223372036854775807', $bindings);
        self::assertNotContains('activo', $bindings);
    }

    public function test_detalle_exitoso_devuelve_actividad_y_destino_inactivos(): void
    {
        $this->detalleDisponible = true;
        $respuesta = $this->controlador->show($this->peticion(), '7');
        self::assertSame(200, $respuesta->getStatusCode());
        $datos = json_decode($respuesta->getContent(), true)['data'];
        self::assertSame('inactivo', $datos['estado']);
        self::assertSame('inactivo', $datos['destino']['estado']);
        self::assertSame('12.30', $datos['costo']);
        self::assertArrayNotHasKey('operador_id', $datos['destino']);
    }

    #[DataProvider('escriturasConConflicto')]
    public function test_conflicto_de_cada_escritura_devuelve_409(string $metodoControlador, string $metodoServicio): void
    {
        $this->servicio->expects(self::once())->method($metodoServicio)
            ->willThrowException(new RuntimeException('DETALLE_PRIVADO', ActividadService::CONFLICTO_DESTINO_CONCURRENTE));
        $respuesta = $this->controlador->{$metodoControlador}($this->peticion('{}'), '7');
        $this->error($respuesta, 409, 'conflicto_concurrente');
        self::assertStringNotContainsString('DETALLE_PRIVADO', $respuesta->getContent());
    }

    public static function escriturasConConflicto(): iterable
    {
        yield ['update', 'actualizar'];
        yield ['destroy', 'eliminar'];
        yield ['toggleEstado', 'toggleEstado'];
    }

    #[DataProvider('idsInvalidos')]
    public function test_detalle_rechaza_id_no_canonico_sin_ejecutar_selecciones(string $id): void
    {
        $this->error($this->controlador->show($this->peticion(), $id), 404, 'actividad_no_encontrada');
        self::assertSame([], $this->selecciones);
    }

    public static function idsInvalidos(): iterable
    {
        foreach (['0', '-1', '01', '1e2', '1.0', ' 1', '9223372036854775808'] as $id) {
            yield [$id];
        }
    }

    public function test_actualizacion_delega_identidad_modelo_y_datos_sin_agregar_campos(): void
    {
        $this->servicio->expects(self::once())->method('actualizar')
            ->with(self::identicalTo($this->identidad), self::callback(
                static fn (Actividad $actividad): bool => (string) $actividad->getKey() === '7',
            ), ['costo' => '0.01'])->willReturn($this->actividad());
        $respuesta = $this->controlador->update($this->peticion('{"costo":"0.01"}'), '7');
        self::assertSame(200, $respuesta->getStatusCode());
        self::assertSame('escritura', $this->selecciones[0][2]);
    }

    public function test_eliminacion_retorna_204_sin_cuerpo(): void
    {
        $this->servicio->expects(self::once())->method('eliminar')
            ->with(self::identicalTo($this->identidad), self::isInstanceOf(Actividad::class));
        $respuesta = $this->controlador->destroy($this->peticion(), '7');
        self::assertSame(204, $respuesta->getStatusCode());
        self::assertSame('', $respuesta->getContent());
    }

    public function test_cambio_estado_devuelve_resultado_del_servicio(): void
    {
        $actividad = $this->actividad();
        $actividad->estado = 'inactivo';
        $this->servicio->expects(self::once())->method('toggleEstado')
            ->with(self::identicalTo($this->identidad), self::isInstanceOf(Actividad::class))
            ->willReturn($actividad);
        $respuesta = $this->controlador->toggleEstado($this->peticion(), '7');
        self::assertSame(200, $respuesta->getStatusCode());
        self::assertSame('inactivo', json_decode($respuesta->getContent(), true)['data']['estado']);
    }

    public function test_listado_utiliza_filtros_validados_y_paginacion_del_servicio(): void
    {
        $request = FiltroOperadorActividadRequest::create('/api/operador/actividades', 'GET', ['estado' => 'inactivo']);
        $request->attributes->set(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD, $this->identidad);
        $factory = new Factory(new Translator(new ArrayLoader, 'es'));
        $request->setValidator($factory->make($request->validationData(), $request->rules()));
        $paginador = new LengthAwarePaginator(new Collection([$this->actividad()]), 1, 15, 1);
        $this->servicio->expects(self::once())->method('listarDelOperador')
            ->with(self::identicalTo($this->identidad), ['estado' => 'inactivo'])->willReturn($paginador);
        // El paginador usa el traductor del contenedor para sus enlaces.
        $contenedorAnterior = Container::getInstance();
        $contenedor = new Container;
        $contenedor->instance('translator', new Translator(new ArrayLoader, 'es'));
        Container::setInstance($contenedor);

        try {
            $respuesta = $this->controlador->index($request);
        } finally {
            Container::setInstance($contenedorAnterior);
        }
        self::assertSame(200, $respuesta->getStatusCode());
        $datos = json_decode($respuesta->getContent(), true)['data'];
        self::assertSame(15, $datos['per_page']);
        self::assertSame(1, $datos['total']);
        self::assertSame('7', $datos['data'][0]['id']);
        self::assertSame([], $this->selecciones);
    }

    private function peticion(string $cuerpo = '', string $tipo = 'application/json'): Request
    {
        $request = Request::create('/api/operador/actividades', 'POST', server: ['CONTENT_TYPE' => $tipo], content: $cuerpo);
        $request->attributes->set(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD, $this->identidad);

        return $request;
    }

    private function actividad(): Actividad
    {
        $actividad = new Actividad;
        $actividad->setRawAttributes(['id' => 7, 'destino_id' => 9, 'nombre' => 'Paseo', 'costo' => '12.30',
            'estado' => 'activo', 'secreto' => 'NO_PUBLICAR']);
        $destino = new Destino;
        $destino->setRawAttributes(['id' => 9, 'nombre' => 'Destino propio', 'estado' => 'inactivo', 'operador_id' => 42]);
        $categoria = new CategoriaInteres;
        $categoria->setRawAttributes(['id' => 3, 'nombre' => 'Cultura']);
        $actividad->setRelation('destino', $destino);
        $actividad->setRelation('categorias', new Collection([$categoria]));

        return $actividad;
    }

    private function error(Response $respuesta, int $estado, string $codigo): void
    {
        self::assertSame($estado, $respuesta->getStatusCode());
        self::assertSame('application/json', $respuesta->headers->get('Content-Type'));
        self::assertFalse($respuesta->isRedirect());
        $datos = json_decode($respuesta->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['error'], array_keys($datos));
        self::assertSame($codigo, $datos['error']['codigo']);
        self::assertIsString($datos['error']['mensaje']);
    }
}
