<?php

namespace Tests\Unit;

use App\Modules\Actividades\Http\Requests\FiltroOperadorActividadRequest;
use Illuminate\Container\Container;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\DatabasePresenceVerifierInterface;
use Illuminate\Validation\Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\InputBag;

final class FiltroOperadorActividadRequestTest extends TestCase
{
    #[DataProvider('filtrosValidosSinDestino')]
    public function test_acepta_filtros_validos_sin_consultar_existencia(array $filtros): void
    {
        $request = $this->peticion($filtros);
        $request->validateResolved();

        self::assertSame($filtros, $request->validated());
    }

    public static function filtrosValidosSinDestino(): iterable
    {
        yield 'sin filtros' => [[]];
        yield 'busqueda' => [['buscar' => 'Caminata cultural']];
        yield 'limite de busqueda' => [['buscar' => str_repeat('á', 100)]];
        yield 'busqueda vacia' => [['buscar' => '']];
        yield 'busqueda nula' => [['buscar' => null]];
        yield 'destino nulo' => [['destino_id' => null]];
        yield 'estado nulo' => [['estado' => null]];
        yield 'activo' => [['estado' => 'activo']];
        yield 'inactivo' => [['estado' => 'inactivo']];
        yield 'pagina como cadena' => [['page' => '1']];
        yield 'pagina como entero' => [['page' => 2]];
        yield 'pagina maxima segura' => [['page' => (string) intdiv(PHP_INT_MAX, 15)]];
        yield 'combinacion' => [['buscar' => 'Cultura', 'estado' => 'inactivo', 'page' => '3']];
    }

    #[DataProvider('identificadoresValidos')]
    public function test_verifica_destino_en_pgsql_sin_perder_precision(int|string $id): void
    {
        $request = $this->peticion(
            ['destino_id' => $id],
            $this->verificadorDeDestino($id),
        );
        $request->validateResolved();

        self::assertSame(['destino_id' => $id], $request->validated());
    }

    public static function identificadoresValidos(): iterable
    {
        yield 'cadena positiva' => ['42'];
        yield 'entero positivo' => [42];
        yield 'BIGINT maximo como cadena' => ['9223372036854775807'];
    }

    #[DataProvider('filtrosInvalidos')]
    public function test_rechaza_filtros_invalidos_sin_consultar_existencia(array $filtros, array $campos): void
    {
        $this->comprobarError($this->peticion($filtros), $campos);
    }

    public static function filtrosInvalidos(): iterable
    {
        yield 'busqueda extensa' => [['buscar' => str_repeat('á', 101)], ['buscar']];
        yield 'busqueda como lista' => [['buscar' => ['Cultura']], ['buscar']];
        yield 'busqueda como booleano' => [['buscar' => true], ['buscar']];
        yield 'busqueda como entero' => [['buscar' => 42], ['buscar']];
        yield 'estado desconocido' => [['estado' => 'pendiente'], ['estado']];
        yield 'estado con mayusculas' => [['estado' => 'ACTIVO'], ['estado']];
        yield 'estado como lista' => [['estado' => ['activo']], ['estado']];
        yield 'estado como booleano' => [['estado' => false], ['estado']];

        $idsInvalidos = [
            'cero' => '0',
            'negativo' => '-1',
            'signo positivo' => '+1',
            'cero inicial' => '01',
            'decimal' => '1.0',
            'cientifico' => '1e2',
            'espacio inicial' => ' 1',
            'espacio final' => '1 ',
            'fuera de BIGINT' => '9223372036854775808',
            'cadena demasiado larga' => str_repeat('9', 60),
            'booleano' => true,
            'float' => 1.0,
            'lista' => ['1'],
            'objeto' => (object) ['id' => '1'],
        ];

        foreach ($idsInvalidos as $nombre => $id) {
            yield 'destino '.$nombre => [['destino_id' => $id], ['destino_id']];
        }

        foreach ([
            'cero' => '0',
            'negativa' => '-1',
            'cero inicial' => '01',
            'cientifica' => '1e2',
            'decimal' => '1.0',
            'float' => 1.0,
            'booleano' => true,
            'lista' => ['1'],
            'nula' => null,
            'vacia' => '',
            'espacios' => ' ',
            'sobre el maximo' => (string) (intdiv(PHP_INT_MAX, 15) + 1),
            'demasiado larga' => str_repeat('9', 60),
        ] as $nombre => $pagina) {
            yield 'pagina '.$nombre => [['page' => $pagina], ['page']];
        }

        foreach (['operador_id', 'identidad', 'rol', 'costo_min', 'per_page', 'orden', 'buscar.extra', '_method'] as $campo) {
            yield 'campo desconocido '.$campo => [[$campo => 'valor'], ['filtros']];
        }

        yield 'campo desconocido aunque sea null' => [['operador_id' => null], ['filtros']];
        yield 'errores acumulados' => [
            ['destino_id' => '0', 'estado' => 'pendiente', 'page' => '0', 'operador_id' => '42'],
            ['destino_id', 'estado', 'page', 'filtros'],
        ];
    }

    public function test_rechaza_destino_inexistente_mediante_verificador_simulado(): void
    {
        $this->comprobarError(
            $this->peticion(['destino_id' => '42'], $this->verificadorDeDestino('42', 0)),
            ['destino_id'],
        );
    }

    public function test_rechaza_parametros_desconocidos_aunque_el_destino_exista(): void
    {
        $this->comprobarError(
            $this->peticion(
                ['destino_id' => '42', 'operador_id' => '99'],
                $this->verificadorDeDestino('42'),
            ),
            ['filtros'],
        );
    }

    public function test_usa_exclusivamente_query_y_no_bolsas_de_cuerpo_ruta_o_cookies(): void
    {
        $request = $this->peticion(['buscar' => 'Cultura', 'page' => '2']);
        $request->request->set('buscar', 'Formulario');
        $request->request->set('operador_id', '99');
        $request->setJson(new InputBag(['buscar' => 'JSON', 'operador_id' => '99']));
        $request->attributes->set('estado', 'inactivo');
        $request->cookies->set('destino_id', '42');

        self::assertSame(['buscar' => 'Cultura', 'page' => '2'], $request->validationData());
        $request->validateResolved();
        self::assertSame(['buscar' => 'Cultura', 'page' => '2'], $request->validated());
        self::assertSame('Formulario', $request->request->get('buscar'));
        self::assertSame('JSON', $request->json()->get('buscar'));
    }

    public function test_no_convierte_fallos_del_verificador_en_error_422(): void
    {
        $fallo = new RuntimeException('Fallo simulado sin conexión real.');
        $verificador = $this->createMock(DatabasePresenceVerifierInterface::class);
        $verificador->expects(self::once())->method('setConnection')->with('pgsql');
        $verificador->expects(self::once())->method('getCount')->willThrowException($fallo);
        $verificador->expects(self::never())->method('getMultiCount');

        $request = $this->peticion(['destino_id' => '42'], $verificador);

        try {
            $request->validateResolved();
            self::fail('Se esperaba propagar el fallo del verificador.');
        } catch (RuntimeException $exception) {
            self::assertSame($fallo, $exception);
        }
    }

    private function peticion(
        array $filtros,
        ?DatabasePresenceVerifierInterface $verificador = null,
    ): FiltroOperadorActividadRequest {
        if ($verificador === null) {
            $verificador = $this->createMock(DatabasePresenceVerifierInterface::class);
            $verificador->expects(self::never())->method('setConnection');
            $verificador->expects(self::never())->method('getCount');
            $verificador->expects(self::never())->method('getMultiCount');
        }

        $container = new Container;
        $factory = new Factory(new Translator(new ArrayLoader, 'es'), $container);
        $factory->setPresenceVerifier($verificador);
        $container->instance(ValidationFactory::class, $factory);

        $request = FiltroOperadorActividadRequest::create(
            '/api/operador/actividades',
            'GET',
            $filtros,
        );
        $request->setContainer($container);

        return $request;
    }

    private function verificadorDeDestino(int|string $id, int $cantidad = 1): DatabasePresenceVerifierInterface
    {
        $verificador = $this->createMock(DatabasePresenceVerifierInterface::class);
        $verificador->expects(self::once())->method('setConnection')->with('pgsql');
        $verificador->expects(self::once())->method('getCount')->with(
            'destinos',
            'id',
            self::identicalTo($id),
            null,
            null,
            [],
        )->willReturn($cantidad);
        $verificador->expects(self::never())->method('getMultiCount');

        return $verificador;
    }

    private function comprobarError(FiltroOperadorActividadRequest $request, array $camposEsperados): void
    {
        try {
            $request->validateResolved();
            self::fail('Se esperaba rechazar los filtros.');
        } catch (HttpResponseException $exception) {
            $respuesta = $exception->getResponse();

            self::assertInstanceOf(JsonResponse::class, $respuesta);
            self::assertSame(422, $respuesta->getStatusCode());
            self::assertSame('application/json', $respuesta->headers->get('Content-Type'));
            self::assertFalse($respuesta->isRedirection());
            self::assertFalse($respuesta->headers->has('Location'));
            self::assertNull($exception->getPrevious());

            $datos = $respuesta->getData(true);
            self::assertSame(['error'], array_keys($datos));
            self::assertSame(['codigo', 'mensaje', 'campos'], array_keys($datos['error']));
            self::assertSame('filtros_invalidos', $datos['error']['codigo']);
            self::assertSame('Los filtros de la consulta no son válidos.', $datos['error']['mensaje']);
            $camposRecibidos = array_keys($datos['error']['campos']);
            sort($camposEsperados);
            sort($camposRecibidos);
            self::assertSame($camposEsperados, $camposRecibidos);

            foreach ($datos['error']['campos'] as $mensajes) {
                self::assertNotEmpty($mensajes);
                self::assertIsString($mensajes[0]);
            }
        }
    }
}
