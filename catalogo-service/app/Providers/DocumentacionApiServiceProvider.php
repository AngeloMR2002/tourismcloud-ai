<?php

namespace App\Providers;

use App\Modules\Catalogo\Documentacion\ReglasValidacionExtractor;
use Dedoc\Scramble\Configuration\ParametersExtractors;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\InfoObject;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\RequestBodyObject;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Server;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\ServiceProvider;

/**
 * Contrato OpenAPI de catalogo-service, generado con Scramble a partir del código y completado aquí con
 * lo que Scramble no puede deducir: la autenticación por identidad firmada, las respuestas de error
 * comunes y los cuerpos de las escrituras (ReglasValidacionExtractor los toma de los validadores).
 * Scramble es una dependencia de desarrollo: en producción no está instalado y este proveedor no hace nada.
 *
 * Exportar: php artisan scramble:export --path=../docs/api/catalogo-service.openapi.json
 */
final class DocumentacionApiServiceProvider extends ServiceProvider
{
    private const ESQUEMA_SEGURIDAD = 'identidadFirmada';

    /** Usuario previsto por prefijo: el catálogo comprueba el rol y la propiedad en cada operación. */
    private const USUARIO_PREVISTO = [
        'api/admin/' => 'administrador de empresa (gestiona los destinos de su empresa) o de la plataforma (solo consulta)',
        'api/operador/' => 'operador turístico (propietario del recurso)',
        'api/proveedor/' => 'proveedor (propietario del recurso)',
        'api/usuario/' => 'usuario autenticado (autor de la valoración)',
        'api/moderacion/' => 'administrador de empresa (reseñas de sus recursos) o de la plataforma, con la acción `valoraciones.eliminar_terceros` en la identidad',
        'api/consulta-catalogo/' => 'servicios internos (backend, itinerary-service) en nombre de un usuario',
    ];

    public function boot(): void
    {
        if (! class_exists(Scramble::class)) {
            return;
        }

        Scramble::configure()
            ->withParametersExtractors(fn (ParametersExtractors $extractores) => $extractores->append(ReglasValidacionExtractor::class))
            ->withDocumentTransformers(fn (OpenApi $openApi) => $this->documento($openApi))
            ->withOperationTransformers(fn (Operation $operacion, RouteInfo $ruta) => $this->operacion($operacion, $ruta));
    }

    private function documento(OpenApi $openApi): void
    {
        $openApi->setInfo((new InfoObject('TourismCloud AI · catalogo-service', (string) config('app.version')))->setDescription(<<<'MD'
            Microservicio dueño de la oferta turística: destinos, categorías de interés, atractivos,
            establecimientos, actividades, rutas con sus paradas, horarios, imágenes y valoraciones.

            **Autenticación.** Las rutas `/catalogo/*` son públicas y solo devuelven información visible (el
            gateway las expone en modo lectura). El resto exige una identidad firmada (ver el esquema
            `identidadFirmada`); el catálogo comprueba además el rol y la propiedad de cada recurso.

            **Versionado.** La versión sigue versionado semántico. Los cambios compatibles (endpoints, campos o
            parámetros opcionales nuevos) no cambian la ruta. Las API internas evolucionan con cambio en
            paralelo (*expand–contract*). La API pública pasará a `/api/v1` cuando tenga consumidores externos.
            MD));

        $openApi->servers = [
            (new Server('http://localhost:8080/api'))->setDescription('Gateway: solo las rutas públicas /catalogo/*'),
            (new Server('http://127.0.0.1:8001/api'))->setDescription('Local, con docker-compose.depuracion.yml'),
            (new Server('http://catalogo:8080/api'))->setDescription('Red interna de docker-compose'),
        ];

        $openApi->components->addSecurityScheme(self::ESQUEMA_SEGURIDAD, SecurityScheme::http('bearer', 'JWT')->setDescription(<<<'MD'
            JWT HS256 de **un solo uso** que firman `backend` e `itinerary-service` con
            `CATALOGO_IDENTIDAD_FIRMADA_SECRET` para cada petición. Cabecera: `alg: HS256`,
            `typ: tourismcloud-admin+jwt`, `kid: catalogo-v1`.

            | Afirmación | Valor |
            | --- | --- |
            | `ver` | `1` |
            | `iss` / `aud` | `tourismcloud-monolito` / `tourismcloud-catalogo` |
            | `sub`, `rol`, `estado` | Usuario, rol y estado en cuyo nombre se llama |
            | `iat` / `exp` | Emisión y vencimiento; como máximo 30 s de vigencia |
            | `jti` | Identificador único: un token reutilizado se rechaza |
            | `method` / `target` | Método HTTP y ruta exacta (con su query string) de esta petición |
            | `content_type` / `body_sha256` | Tipo de contenido y hash SHA-256 del cuerpo enviado |
            | `accion` (opcional) | Solo `valoraciones.eliminar_terceros`, para moderar valoraciones |

            Un token solo sirve para la petición exacta para la que se firmó: otro método, otra ruta o un cuerpo
            distinto lo invalidan.
            MD));
    }

    private function operacion(Operation $operacion, RouteInfo $ruta): void
    {
        $uri = $ruta->route->uri();
        $this->documentarActividades($operacion, $uri, strtoupper($ruta->method));

        if (preg_match('/\{[^}]+\}/', $uri) === 1) {
            $mensaje = (new ObjectType)->addProperty('message', new StringType)->setRequired(['message']);
            $this->agregarRespuesta($operacion, 404, 'El recurso no existe, no es visible o no pertenece al usuario. No se distingue entre esos casos.',
                Schema::fromType($mensaje->examples([['message' => 'Recurso no encontrado.']])));
        }

        // La portada de actividades no usa multipart: el cuerpo es el binario de la imagen.
        if ($uri === 'api/operador/actividades/{id}/portada' && strtoupper($ruta->method) === 'POST') {
            $cuerpo = RequestBodyObject::make()->required()
                ->description('Binario de la imagen (hasta 5 MB). El tipo se indica en la cabecera Content-Type.');
            foreach (['image/jpeg', 'image/png', 'image/webp'] as $tipo) {
                $cuerpo->setContent($tipo, Schema::fromType((new StringType)->format('binary')));
            }
            $operacion->addRequestBodyObject($cuerpo);
            $this->agregarRespuesta($operacion, 415, 'El Content-Type no es image/jpeg, image/png ni image/webp.',
                $this->errorIdentidad('tipo_no_admitido', 'El formato de imagen no está permitido.'));
        }

        $this->enumerarEnteros($operacion);

        $middleware = array_filter($ruta->route->gatherMiddleware(), 'is_string');
        if (! in_array('identidad.firmada', $middleware, true)) {
            $operacion->security = [];

            return;
        }

        $operacion->addSecurity(new SecurityRequirement([self::ESQUEMA_SEGURIDAD => []]));

        foreach (self::USUARIO_PREVISTO as $prefijo => $usuario) {
            if (str_starts_with($uri, $prefijo)) {
                $operacion->description(trim($operacion->description."\n\n**Usuario previsto:** {$usuario}."));
                break;
            }
        }

        // El 401 lo emite el middleware de identidad: sustituye al que Scramble infiere de las comprobaciones defensivas.
        $operacion->responses = array_values(array_filter($operacion->responses ?? [],
            fn ($respuesta): bool => ! ($respuesta instanceof Response && (string) $respuesta->code === '401')));
        $this->agregarRespuesta($operacion, 401, 'Falta la identidad firmada, no es válida, venció o ya se usó.',
            $this->errorIdentidad('identidad_no_autenticada', 'Se requiere una identidad firmada válida.'));
        $this->agregarRespuesta($operacion, 403, 'El rol no corresponde, la cuenta está inactiva o el recurso pertenece a otro usuario.',
            $this->errorIdentidad('acceso_denegado', 'La identidad no tiene permiso para esta operación.'));
        $this->agregarRespuesta($operacion, 503, 'La verificación de identidad no está disponible.',
            $this->errorIdentidad('identidad_no_disponible', 'La verificación de identidad no está disponible temporalmente.'));
    }

    private function errorIdentidad(string $codigo, string $mensaje): Schema
    {
        $detalle = (new ObjectType)
            ->addProperty('codigo', new StringType)
            ->addProperty('mensaje', new StringType)
            ->setRequired(['codigo', 'mensaje']);
        $error = (new ObjectType)->addProperty('error', $detalle)->setRequired(['error']);

        return Schema::fromType($error->examples([['error' => ['codigo' => $codigo, 'mensaje' => $mensaje]]]));
    }

    /**
     * Rule::in([9, 15, 30]) llega a Scramble como enumeración de textos aunque el campo sea entero; se
     * devuelven a números para que el contrato sea coherente con su tipo.
     */
    private function enumerarEnteros(Operation $operacion): void
    {
        foreach ($operacion->parameters as $parametro) {
            $tipo = $parametro instanceof Parameter && $parametro->schema instanceof Schema ? $parametro->schema->type : null;
            if ($tipo instanceof IntegerType && $tipo->enum !== []) {
                $tipo->enum(array_map(fn ($valor) => is_string($valor) && ctype_digit($valor) ? (int) $valor : $valor, $tipo->enum));
            }
        }
    }

    /**
     * Las operaciones de actividades responden desde un cierre que Scramble no analiza y usan el formato de
     * error {error: {codigo, mensaje}}: aquí se declaran sus códigos reales.
     */
    private function documentarActividades(Operation $operacion, string $uri, string $metodo): void
    {
        if (! str_starts_with($uri, 'api/operador/actividades')) {
            return;
        }

        $ruta = $metodo.' '.$uri;
        $esExito = fn ($respuesta): bool => $respuesta instanceof Response && (string) $respuesta->code === '200';

        if ($ruta === 'POST api/operador/actividades') {
            foreach (array_filter($operacion->responses ?? [], $esExito) as $respuesta) {
                $respuesta->setCode(201)->setDescription('Actividad creada.');
            }
        }
        if ($ruta === 'DELETE api/operador/actividades/{id}') {
            $operacion->responses = array_values(array_filter($operacion->responses ?? [], fn ($respuesta): bool => ! $esExito($respuesta)));
            $operacion->addResponse(Response::make(204)->setDescription('Actividad eliminada. Sin contenido.'));
        }
        if (str_contains($uri, '{id}')) {
            $this->agregarRespuesta($operacion, 404, 'La actividad no existe o no pertenece a la organización del operador.',
                $this->errorIdentidad('actividad_no_encontrada', 'La actividad no está disponible.'));
        }
        if (in_array($ruta, ['POST api/operador/actividades', 'PATCH api/operador/actividades/{id}', 'POST api/operador/actividades/{id}/portada'], true)) {
            $detalle = (new ObjectType)
                ->addProperty('codigo', new StringType)
                ->addProperty('mensaje', new StringType)
                ->addProperty('campos', (new ObjectType)->additionalProperties((new ArrayType)->setItems(new StringType)))
                ->setRequired(['codigo', 'mensaje', 'campos']);
            $this->agregarRespuesta($operacion, 422, 'Los datos no son válidos; `campos` indica los errores de cada campo.',
                Schema::fromType((new ObjectType)->addProperty('error', $detalle)->setRequired(['error'])->examples([[
                    'error' => ['codigo' => 'datos_invalidos', 'mensaje' => 'Los datos enviados no son válidos.', 'campos' => ['nombre' => ['El nombre es obligatorio.']]],
                ]])));
        }
        if (in_array($ruta, ['POST api/operador/actividades', 'PATCH api/operador/actividades/{id}'], true)) {
            $this->agregarRespuesta($operacion, 409, 'El destino cambió durante la operación; se puede reintentar.',
                $this->errorIdentidad('conflicto_concurrente', 'La actividad cambió durante la operación.'));
        }
    }

    private function agregarRespuesta(Operation $operacion, int $codigo, string $descripcion, Schema $esquema): void
    {
        foreach ($operacion->responses ?? [] as $respuesta) {
            if ($respuesta instanceof Response && (string) $respuesta->code === (string) $codigo) {
                return;
            }
        }

        $operacion->addResponse(Response::make($codigo)->setDescription($descripcion)->setContent('application/json', $esquema));
    }
}
