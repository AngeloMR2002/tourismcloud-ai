<?php

namespace App\Providers;

use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\InfoObject;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Server;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\ServiceProvider;

/**
 * Contrato OpenAPI de itinerary-service, generado con Scramble a partir del código (rutas, validaciones
 * y recursos) y completado aquí con lo que Scramble no puede deducir: la autenticación por identidad
 * firmada y las respuestas de error comunes. Scramble es una dependencia de desarrollo: en las
 * imágenes de producción no está instalado y este proveedor no hace nada.
 *
 * Exportar: php artisan scramble:export --path=../docs/api/itinerary-service.openapi.json
 */
final class DocumentacionApiServiceProvider extends ServiceProvider
{
    private const ESQUEMA_SEGURIDAD = 'identidadFirmada';

    public function boot(): void
    {
        if (! class_exists(Scramble::class)) {
            return;
        }

        Scramble::configure()
            ->withDocumentTransformers(fn (OpenApi $openApi) => $this->documento($openApi))
            ->withOperationTransformers(fn (Operation $operacion, RouteInfo $ruta) => $this->operacion($operacion, $ruta));
    }

    private function documento(OpenApi $openApi): void
    {
        $openApi->setInfo((new InfoObject('TourismCloud AI · itinerary-service', (string) config('app.version')))->setDescription(<<<'MD'
            Microservicio de preferencias del turista e itinerarios (días, visitas, agenda y resúmenes). Guarda
            también las propuestas de IA que el turista acepta. Solo lo llama `backend`.

            **Autenticación.** Todas las rutas exigen una identidad firmada (ver el esquema `identidadFirmada`)
            y un rol concreto. Para consultar el catálogo, este servicio firma sus propias peticiones en nombre
            del usuario con `CATALOGO_IDENTIDAD_FIRMADA_SECRET`.

            **Versionado.** La versión sigue versionado semántico. Los cambios compatibles (endpoints, campos o
            parámetros opcionales nuevos) no cambian la ruta. Las API internas evolucionan con cambio en
            paralelo (*expand–contract*): se añade lo nuevo, los clientes migran y después se retira lo antiguo.
            MD));

        $openApi->servers = [
            (new Server('http://127.0.0.1:8002/api'))->setDescription('Local, con docker-compose.depuracion.yml'),
            (new Server('http://itinerary:8080/api'))->setDescription('Red interna de docker-compose'),
        ];

        $openApi->components->addSecurityScheme(self::ESQUEMA_SEGURIDAD, SecurityScheme::http('bearer', 'JWT')->setDescription(<<<'MD'
            JWT HS256 de **un solo uso** que firma `backend` con `ITINERARY_IDENTIDAD_FIRMADA_SECRET` para cada
            petición. Cabecera: `alg: HS256`, `typ: tourismcloud-admin+jwt`, `kid: itinerary-v1`.

            | Afirmación | Valor |
            | --- | --- |
            | `ver` | `1` |
            | `iss` / `aud` | `tourismcloud-monolito` / `tourismcloud-itinerary` |
            | `sub`, `rol`, `estado` | Usuario, rol y estado (`activo`) |
            | `iat` / `exp` | Emisión y vencimiento; como máximo 30 s de vigencia |
            | `jti` | Identificador único: un token reutilizado se rechaza |
            | `method` / `target` | Método HTTP y ruta exacta (con su query string) de esta petición |
            | `content_type` / `body_sha256` | Tipo de contenido y hash SHA-256 del cuerpo enviado |

            Un token solo sirve para la petición exacta para la que se firmó: otro método, otra ruta o un cuerpo
            distinto lo invalidan.
            MD));
    }

    private function operacion(Operation $operacion, RouteInfo $ruta): void
    {
        $middleware = array_filter($ruta->route->gatherMiddleware(), 'is_string');
        $identidad = collect($middleware)->first(fn (string $nombre): bool => str_starts_with($nombre, 'identidad.firmada'));

        if ($identidad === null) {
            return;
        }

        $operacion->addSecurity(new SecurityRequirement([self::ESQUEMA_SEGURIDAD => []]));

        if (str_contains($identidad, ':')) {
            $roles = explode(',', explode(':', $identidad, 2)[1]);
            $requisito = collect($roles)->map(fn (string $rol): string => match ($rol) {
                'administrador_plataforma' => '`administrador_plataforma` (sin empresa)',
                'turista' => '`turista`',
                default => "`{$rol}` de una empresa (solo datos de su empresa)",
            })->implode(' o ').', con la cuenta activa.';
            $operacion->description(trim($operacion->description."\n\n**Rol requerido:** {$requisito}"));
        }

        if (preg_match('/\{[^}]+\}/', $ruta->route->uri()) === 1) {
            $mensaje = (new ObjectType)->addProperty('message', new StringType)->setRequired(['message']);
            $this->agregarRespuesta($operacion, 404, 'El recurso no existe o no pertenece al usuario. No se distingue entre ambos casos.',
                Schema::fromType($mensaje->examples([['message' => 'Recurso no encontrado.']])));
        }

        $this->agregarRespuesta($operacion, 401, 'Falta la identidad firmada, no es válida, venció o ya se usó.',
            $this->errorIdentidad('identidad_no_autenticada', 'Se requiere una identidad firmada válida.'));
        $this->agregarRespuesta($operacion, 403, 'El rol no corresponde a la ruta o la cuenta está inactiva.',
            $this->errorIdentidad('acceso_denegado', 'La identidad no tiene permiso para esta operación.'));
        $this->agregarRespuesta($operacion, 503, 'La verificación de identidad o el catálogo no están disponibles.',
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
