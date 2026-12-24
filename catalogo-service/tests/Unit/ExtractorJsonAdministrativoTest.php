<?php

namespace Tests\Unit;

use App\Http\ExtractorJsonAdministrativo;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\InputBag;

final class ExtractorJsonAdministrativoTest extends TestCase
{
    public function test_conserva_tipos_valores_y_campos_desconocidos(): void
    {
        $request = $this->peticion(
            '{"costo":"12.30","espacios":" 12 ","vacio":"","cientifico":"1e3","entero":12,"cero":0,"negativo":-2,"verdadero":true,"falso":false,"nulo":null,"desconocido":{"valor":"original"},"lista":[1,"2",false,null],"objeto":{},"lista_vacia":[]}'
        );

        $datos = (new ExtractorJsonAdministrativo)->extraer($request);

        self::assertCount(14, $datos);
        self::assertSame('12.30', $datos['costo']);
        self::assertSame(' 12 ', $datos['espacios']);
        self::assertSame('', $datos['vacio']);
        self::assertSame('1e3', $datos['cientifico']);
        self::assertSame(12, $datos['entero']);
        self::assertSame(0, $datos['cero']);
        self::assertSame(-2, $datos['negativo']);
        self::assertTrue($datos['verdadero']);
        self::assertFalse($datos['falso']);
        self::assertNull($datos['nulo']);
        self::assertInstanceOf(stdClass::class, $datos['desconocido']);
        self::assertSame('original', $datos['desconocido']->valor);
        self::assertSame([1, '2', false, null], $datos['lista']);
        self::assertInstanceOf(stdClass::class, $datos['objeto']);
        self::assertSame([], get_object_vars($datos['objeto']));
        self::assertSame([], $datos['lista_vacia']);
    }

    public function test_acepta_objeto_raiz_vacio(): void
    {
        self::assertSame([], (new ExtractorJsonAdministrativo)->extraer($this->peticion('{}')));
    }

    public function test_conserva_el_mayor_entero_representable_sin_convertirlo(): void
    {
        $datos = (new ExtractorJsonAdministrativo)->extraer(
            $this->peticion('{"entero":'.PHP_INT_MAX.',"id_cadena":"9223372036854775807"}')
        );

        self::assertSame(PHP_INT_MAX, $datos['entero']);
        self::assertSame('9223372036854775807', $datos['id_cadena']);
    }

    #[DataProvider('cuerposValidos')]
    public function test_acepta_estructuras_y_escapes_sin_falsos_duplicados(string $cuerpo): void
    {
        $datos = (new ExtractorJsonAdministrativo)->extraer($this->peticion($cuerpo));

        self::assertIsArray($datos);
    }

    public static function cuerposValidos(): iterable
    {
        yield 'mismos nombres en objetos distintos' => ['{"a":{"id":1},"b":{"id":2}}'];
        yield 'mismos nombres en objetos de lista' => ['{"lista":[{"id":1},{"id":2}]}'];
        yield 'mismo nombre en padre e hijo' => ['{"id":{"id":1}}'];
        yield 'clave y valor iguales' => ['{"nombre":"nombre","otro":"nombre"}'];
        yield 'nombre numerico y cero inicial diferentes' => ['{"0":1,"00":2}'];
        yield 'unicode sin normalizacion adicional' => ['{"\u00e9":1,"e\u0301":2}'];
        yield 'estructuras dentro de strings' => ['{"texto":"texto : { } [ ] ,","otro":1}'];
        yield 'comillas y barras escapadas' => ['{"texto":"\"nombre\": {\"x\":1}, barra: \\\\ y final","otro":2}'];
        yield 'barra escapada al final del valor' => ['{"texto":"\\\\","otro":1}'];
        yield 'unicode y surrogate valido' => ['{"texto":"Perú","emoji":"\uD83D\uDE00"}'];
        yield 'anidamiento bajo el limite' => ['{"valor":'.str_repeat('[', 29).'0'.str_repeat(']', 29).'}'];
    }

    #[DataProvider('tiposContenidoValidos')]
    public function test_acepta_variaciones_permitidas_de_content_type(string $tipo): void
    {
        $request = $this->peticion('{"valor":1}', $tipo);
        $cabecerasOriginales = $request->headers->all();

        self::assertSame(['valor' => 1], (new ExtractorJsonAdministrativo)->extraer($request));
        self::assertSame($cabecerasOriginales, $request->headers->all());
    }

    public static function tiposContenidoValidos(): iterable
    {
        yield 'simple' => ['application/json'];
        yield 'mayusculas' => ['APPLICATION/JSON'];
        yield 'charset' => ['application/json; charset=utf-8'];
        yield 'sin espacio' => ['application/json;charset=UTF-8'];
        yield 'charset entre comillas' => ['Application/Json; charset="UTF-8"'];
        yield 'espacio antes del separador' => ['application/json ; charset=utf-8'];
        yield 'tabulaciones y espacios externos' => [" \tapplication/json\t;\tCHARSET=\"utf-8\"\t "];
    }

    #[DataProvider('tiposContenidoInvalidos')]
    public function test_rechaza_content_type_no_admitido(string|array|null $tipo): void
    {
        $this->comprobarError($this->peticion('{}', $tipo), 415, 'tipo_contenido_no_admitido');
    }

    public static function tiposContenidoInvalidos(): iterable
    {
        yield 'ausente' => [null];
        yield 'vacio' => [''];
        yield 'texto' => ['text/plain'];
        yield 'multipart' => ['multipart/form-data; boundary=example'];
        yield 'sufijo json no acordado' => ['application/problem+json'];
        yield 'charset distinto' => ['application/json; charset=iso-8859-1'];
        yield 'parametro desconocido' => ['application/json; version=1'];
        yield 'charset repetido' => ['application/json; charset=utf-8; charset=utf-8'];
        yield 'valor combinado' => ['application/json, application/json'];
        yield 'multiples valores visibles' => [['application/json', 'application/json']];
        yield 'espacio alrededor de barra' => ['application /json'];
        yield 'espacio alrededor de igual' => ['application/json; charset =utf-8'];
        yield 'parametro vacio' => ['application/json;'];
        yield 'salto de linea' => ["application/json\n"];
    }

    #[DataProvider('cuerposRechazados')]
    public function test_rechaza_cuerpos_invalidos_con_error_estructurado(
        string $cuerpo,
        int $estado,
        string $codigo,
    ): void {
        $this->comprobarError($this->peticion($cuerpo), $estado, $codigo);
    }

    public static function cuerposRechazados(): iterable
    {
        foreach (['', ' ', '{"a":', '{"a":1,}', '{"a":1}{}', '{"a":/*comentario*/1}', '{"a":"\q"}'] as $indice => $cuerpo) {
            yield 'sintaxis '.$indice => [$cuerpo, 400, 'json_invalido'];
        }

        yield 'utf8 invalido' => ["{\"texto\":\"\xFF\"}", 400, 'json_invalido'];
        yield 'bom utf8' => ["\xEF\xBB\xBF{}", 400, 'json_invalido'];
        yield 'surrogate incompleto' => ['{"texto":"\uD800"}', 400, 'json_invalido'];
        yield 'profundidad excedida' => ['{"valor":'.str_repeat('[', 32).'0'.str_repeat(']', 32).'}', 400, 'json_invalido'];

        foreach (['[]', '[{}]', '"texto"', '12', '1.5', 'true', 'false', 'null'] as $cuerpo) {
            yield 'raiz '.$cuerpo => [$cuerpo, 400, 'objeto_json_requerido'];
        }

        $duplicados = [
            'simple' => '{"a":1,"a":2}',
            'unicode ascii' => '{"nombre":1,"\u006eombre":2}',
            'unicode no ascii' => '{"é":1,"\u00e9":2}',
            'surrogate equivalente' => '{"😀":1,"\uD83D\uDE00":2}',
            'nombre numerico' => '{"0":1,"\u0030":2}',
            'nombre vacio' => '{"":1,"":2}',
            'anidado' => '{"a":{"id":1,"id":2}}',
            'objeto en lista' => '{"a":[{"id":1,"id":2}]}',
            'comilla escapada' => '{"a\"b":1,"a\u0022b":2}',
            'barra escapada' => '{"a\\\\b":1,"a\u005cb":2}',
            'duplicado antes de float' => '{"a":1.5,"a":2}',
            'duplicado despues de float' => '{"a":1,"a":2.5}',
        ];

        foreach ($duplicados as $nombre => $cuerpo) {
            yield 'duplicado '.$nombre => [$cuerpo, 400, 'claves_json_duplicadas'];
        }

        foreach ([' ', "\t", "\r", "\n", " \t\r\n"] as $indice => $espacios) {
            yield 'espacios JSON antes de dos puntos '.$indice => [
                '{"a"'.$espacios.':1,"a"'.$espacios.':2}',
                400,
                'claves_json_duplicadas',
            ];
        }

        foreach (['1.0', '12.30', '1e0', '1e-10', '-1.5', '1e400', '9223372036854775808'] as $numero) {
            yield 'float '.$numero => ['{"numero":'.$numero.'}', 422, 'numero_json_no_admitido'];
        }

        yield 'float en objeto desconocido' => ['{"desconocido":{"numero":1.5}}', 422, 'numero_json_no_admitido'];
        yield 'float en lista anidada' => ['{"lista":[{"lista":[1,2.5]}]}', 422, 'numero_json_no_admitido'];
        yield 'NaN no es JSON' => ['{"numero":NaN}', 400, 'json_invalido'];
        yield 'Infinity no es JSON' => ['{"numero":Infinity}', 400, 'json_invalido'];
    }

    #[DataProvider('tamanosPermitidos')]
    public function test_acepta_cuerpos_hasta_el_limite_exacto_de_bytes(int $tamano): void
    {
        $texto = str_repeat('a', $tamano - 12);
        $cuerpo = '{"texto":"'.$texto.'"}';

        self::assertSame($tamano, strlen($cuerpo));
        self::assertSame(['texto' => $texto], (new ExtractorJsonAdministrativo)->extraer($this->peticion($cuerpo)));
    }

    public static function tamanosPermitidos(): iterable
    {
        yield 'un byte por debajo' => [65535];
        yield 'limite exacto' => [65536];
    }

    public function test_rechaza_un_byte_sobre_el_limite(): void
    {
        $cuerpo = '{"texto":"'.str_repeat('a', 65537 - 12).'"}';

        self::assertSame(65537, strlen($cuerpo));
        $this->comprobarError($this->peticion($cuerpo), 413, 'cuerpo_demasiado_grande');
    }

    public function test_cuenta_bytes_utf8_y_no_caracteres(): void
    {
        $texto = str_repeat('á', 32762);
        $cuerpo = '{"texto":"'.$texto.'"}';

        self::assertSame(65536, strlen($cuerpo));
        self::assertSame(['texto' => $texto], (new ExtractorJsonAdministrativo)->extraer($this->peticion($cuerpo)));
        $this->comprobarError($this->peticion($cuerpo.' '), 413, 'cuerpo_demasiado_grande');
    }

    public function test_respeta_precedencia_de_content_type_y_tamano(): void
    {
        $cuerpo = str_repeat('x', 65537);

        $this->comprobarError($this->peticion($cuerpo, 'text/plain'), 415, 'tipo_contenido_no_admitido');
        $this->comprobarError($this->peticion($cuerpo), 413, 'cuerpo_demasiado_grande');
    }

    public function test_ignora_bolsas_normalizadas_y_no_modifica_la_peticion(): void
    {
        $cuerpo = " \n".'{"costo":" 12 ","latitud":"","desconocido":true}'."\r\n";
        $request = $this->peticion($cuerpo, 'Application/JSON');
        $request->query->set('costo', 'query');
        $request->attributes->set('costo', 'ruta');
        $request->cookies->set('costo', 'cookie');
        $request->request->set('costo', 'formulario');
        $request->setJson(new InputBag(['costo' => '12', 'latitud' => null]));
        $cabeceras = $request->headers->all();

        $datos = (new ExtractorJsonAdministrativo)->extraer($request);

        self::assertSame(['costo' => ' 12 ', 'latitud' => '', 'desconocido' => true], $datos);
        self::assertSame($cuerpo, $request->getContent());
        self::assertSame($cabeceras, $request->headers->all());
        self::assertSame(['costo' => '12', 'latitud' => null], $request->json()->all());
        self::assertSame('query', $request->query->get('costo'));
        self::assertSame('ruta', $request->attributes->get('costo'));
        self::assertSame('cookie', $request->cookies->get('costo'));
        self::assertSame('formulario', $request->request->get('costo'));
    }

    public function test_no_conserva_claves_entre_llamadas_ni_tras_un_error(): void
    {
        $extractor = new ExtractorJsonAdministrativo;

        self::assertSame(['a' => 1], $extractor->extraer($this->peticion('{"a":1}')));
        $this->comprobarError($this->peticion('{"a":1,"a":2}'), 400, 'claves_json_duplicadas', $extractor);
        self::assertSame(['a' => 2], $extractor->extraer($this->peticion('{"a":2}')));
    }

    private function peticion(string $cuerpo, string|array|null $tipo = 'application/json'): Request
    {
        $request = Request::create('/api/operador/actividades', 'POST', content: $cuerpo);

        if ($tipo === null) {
            $request->headers->remove('Content-Type');
        } else {
            $request->headers->set('Content-Type', $tipo);
        }

        return $request;
    }

    private function comprobarError(
        Request $request,
        int $estado,
        string $codigo,
        ?ExtractorJsonAdministrativo $extractor = null,
    ): void {
        $cuerpoOriginal = $request->getContent();
        $cabecerasOriginales = $request->headers->all();

        try {
            ($extractor ?? new ExtractorJsonAdministrativo)->extraer($request);
            self::fail('Se esperaba el rechazo del cuerpo administrativo.');
        } catch (HttpResponseException $exception) {
            $respuesta = $exception->getResponse();
            $mensajes = [
                'json_invalido' => 'El cuerpo JSON no es válido.',
                'objeto_json_requerido' => 'Se requiere un objeto JSON raíz.',
                'claves_json_duplicadas' => 'El objeto JSON contiene claves duplicadas.',
                'cuerpo_demasiado_grande' => 'El cuerpo excede el tamaño permitido.',
                'tipo_contenido_no_admitido' => 'El tipo de contenido no está admitido.',
                'numero_json_no_admitido' => 'El cuerpo contiene un valor numérico no admitido.',
            ];

            self::assertInstanceOf(JsonResponse::class, $respuesta);
            self::assertSame($estado, $respuesta->getStatusCode());
            self::assertSame('application/json', $respuesta->headers->get('Content-Type'));
            self::assertSame([
                'error' => ['codigo' => $codigo, 'mensaje' => $mensajes[$codigo]],
            ], $respuesta->getData(true));
            self::assertNull($exception->getPrevious());
            self::assertSame($cuerpoOriginal, $request->getContent());
            self::assertSame($cabecerasOriginales, $request->headers->all());
        }
    }
}
