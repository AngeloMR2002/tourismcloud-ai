<?php

namespace App\Providers;

use App\Modules\GeneracionItinerarios\Http\Requests\GenerarItinerarioRequest;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\InfoObject;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Server;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\NumberType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Support\ServiceProvider;

/**
 * Contrato OpenAPI de ai-service, generado con Scramble a partir del código (rutas, validaciones y
 * respuestas) y completado aquí con lo que Scramble no puede deducir: la autenticación por identidad
 * firmada y las respuestas de error comunes. Scramble es una dependencia de desarrollo: en las
 * imágenes de producción no está instalado y este proveedor no hace nada.
 *
 * Exportar: php artisan scramble:export --path=../docs/api/ai-service.openapi.json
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
        $openApi->setInfo((new InfoObject('TourismCloud AI · ai-service', (string) config('app.version')))->setDescription(<<<'MD'
            Microservicio de Inteligencia Artificial: genera itinerarios personalizados que respetan las
            restricciones del turista y ordena recomendaciones. Solo lo llama `backend`.

            **Autenticación.** Todas las rutas exigen una identidad firmada (ver el esquema `identidadFirmada`).

            **Versionado.** La versión sigue versionado semántico. Los cambios compatibles (endpoints, campos o
            parámetros opcionales nuevos) no cambian la ruta. Las API internas evolucionan con cambio en
            paralelo (*expand–contract*): se añade lo nuevo, los clientes migran y después se retira lo antiguo.
            MD));

        $openApi->servers = [
            (new Server('http://127.0.0.1:8003/api'))->setDescription('Local, con docker-compose.depuracion.yml'),
            (new Server('http://ai:8080/api'))->setDescription('Red interna de docker-compose'),
        ];

        $openApi->components->addSecurityScheme(self::ESQUEMA_SEGURIDAD, SecurityScheme::http('bearer', 'JWT')->setDescription(<<<'MD'
            JWT HS256 de **un solo uso** que firma `backend` con `AI_IDENTIDAD_FIRMADA_SECRET` para cada
            petición. Cabecera: `alg: HS256`, `typ: tourismcloud-admin+jwt`, `kid: ai-v1`.

            | Afirmación | Valor |
            | --- | --- |
            | `ver` | `1` |
            | `iss` / `aud` | `tourismcloud-monolito` / `tourismcloud-ai` |
            | `sub`, `rol`, `estado`, `org` | Usuario, rol, estado (`activo`) y organización (o `null`) |
            | `iat` / `exp` | Emisión y vencimiento; como máximo 30 s de vigencia |
            | `jti` | Identificador único: un token reutilizado se rechaza |
            | `method` / `target` | Método HTTP y ruta exacta (con su query string) de esta petición |
            | `content_type` / `body_sha256` | Tipo de contenido y hash SHA-256 del cuerpo enviado |

            Un token solo sirve para la petición exacta para la que se firmó: otro método, otra ruta o un cuerpo
            distinto lo invalidan.
            MD));

        // Scramble lee las reglas base de GenerarItinerarioRequest, pero el endpoint las reemplaza por
        // «missing» para estos campos: se rechazan en el cuerpo porque salen de las preferencias guardadas.
        $generacion = $openApi->components->schemas[GenerarItinerarioRequest::class] ?? null;
        if ($generacion instanceof Schema && $generacion->type instanceof ObjectType) {
            foreach (['presupuesto_maximo', 'jornada_preferida'] as $rechazado) {
                unset($generacion->type->properties[$rechazado]);
            }
        }
    }

    private function operacion(Operation $operacion, RouteInfo $ruta): void
    {
        if ($ruta->route->uri() === 'api/ia/itinerarios/generar') {
            $this->documentarResultado($operacion);
        }

        $middleware = array_filter($ruta->route->gatherMiddleware(), 'is_string');
        $identidad = collect($middleware)->first(fn (string $nombre): bool => str_starts_with($nombre, 'identidad.firmada'));

        if ($identidad === null) {
            return;
        }

        $operacion->addSecurity(new SecurityRequirement([self::ESQUEMA_SEGURIDAD => []]));

        if (str_contains($identidad, ':')) {
            $rol = explode(':', $identidad, 2)[1];
            $operacion->description(trim($operacion->description."\n\n**Rol requerido:** `{$rol}`, con la cuenta activa."));
        }

        if (preg_match('/\{[^}]+\}/', $ruta->route->uri()) === 1) {
            $mensaje = (new ObjectType)->addProperty('message', new StringType)->setRequired(['message']);
            $this->agregarRespuesta($operacion, 404, 'El recurso no existe o no pertenece al usuario. No se distingue entre ambos casos.',
                Schema::fromType($mensaje->examples([['message' => 'Not Found']])));
        }

        $this->agregarRespuesta($operacion, 401, 'Falta la identidad firmada, no es válida, venció o ya se usó.',
            $this->errorIdentidad('identidad_no_autenticada', 'Se requiere una identidad firmada válida.'));
        $this->agregarRespuesta($operacion, 403, 'El rol no corresponde a la ruta o la cuenta está inactiva.',
            $this->errorIdentidad('acceso_denegado', 'La identidad no tiene permiso para esta operación.'));
        $this->agregarRespuesta($operacion, 503, 'La verificación de identidad o una dependencia (catálogo, Firestore, LLM) no está disponible.',
            $this->errorIdentidad('identidad_no_disponible', 'La verificación de identidad no está disponible temporalmente.'));

        if (collect($middleware)->contains(fn (string $nombre): bool => str_starts_with($nombre, 'throttle:'))) {
            $mensaje = (new ObjectType)->addProperty('message', new StringType)->setRequired(['message']);
            $this->agregarRespuesta($operacion, 429, 'Se superó el límite de generaciones por usuario. La cabecera `Retry-After` indica los segundos de espera.',
                Schema::fromType($mensaje->examples([['message' => 'Too Many Attempts.']])));
        }
    }

    /**
     * Precisa el resultado de la generación donde Scramble no llega: los tramos se componen con el operador de
     * unión de arreglos (que infiere como arreglo genérico) y la interpretación y su explicación solo existen
     * cuando interviene un proveedor LLM.
     */
    private function documentarResultado(Operation $operacion): void
    {
        foreach ($operacion->responses ?? [] as $respuesta) {
            $esquema = $respuesta instanceof Response && (string) $respuesta->code === '201' ? $respuesta->getContent('application/json') : null;
            $resultado = $esquema instanceof Schema && $esquema->type instanceof ObjectType ? $esquema->type->properties['resultado'] ?? null : null;
            if (! $resultado instanceof ObjectType) {
                continue;
            }

            $resultado->setRequired(array_values(array_diff($resultado->required, ['interpretacion', 'explicacion_propuesta'])));

            $dias = $resultado->properties['dias'] ?? null;
            $dia = $dias instanceof ArrayType ? $dias->items : null;
            if ($dia instanceof ObjectType) {
                $ruta = (new ObjectType)
                    ->addProperty('ruta_id', new StringType)
                    ->addProperty('distancia_tramo_registrada_km', (new NumberType)->nullable(true))
                    ->setRequired(['ruta_id', 'distancia_tramo_registrada_km']);
                $tramo = (new ObjectType)
                    ->addProperty('desde_visita', new IntegerType)
                    ->addProperty('hasta_visita', new IntegerType)
                    ->addProperty('distancia_linea_recta_km', (new NumberType)->nullable(true))
                    ->addProperty('tiempo_a_pie_estimado_min', (new IntegerType)->nullable(true))
                    ->addProperty('rutas_registradas', (new ArrayType)->setItems($ruta))
                    ->addProperty('minutos_reservados', new IntegerType)
                    ->setRequired(['desde_visita', 'hasta_visita', 'distancia_linea_recta_km', 'tiempo_a_pie_estimado_min', 'rutas_registradas', 'minutos_reservados']);
                $dia->addProperty('desplazamientos', (new ArrayType)->setItems($tramo)
                    ->setDescription('Traslado entre cada par de visitas consecutivas del día.'));
            }
        }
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
