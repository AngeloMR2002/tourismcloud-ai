<?php

namespace App\Providers;

use App\Modules\Itinerarios\Documentacion\ReglasValidacionExtractor;
use Dedoc\Scramble\Configuration\ParametersExtractors;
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
 * Contrato OpenAPI de los endpoints JSON del backend (el resto son páginas web). Generado con Scramble y
 * completado aquí con la autenticación por sesión y CSRF. Scramble es una dependencia de desarrollo: en
 * las imágenes de producción no está instalado y este proveedor no hace nada.
 *
 * Exportar: php artisan scramble:export --path=../docs/api/backend.openapi.json
 */
final class DocumentacionApiServiceProvider extends ServiceProvider
{
    private const RUTA_ACEPTAR = 'api/ia/itinerarios/propuestas/{id}/aceptar';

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
        $openApi->setInfo((new InfoObject('TourismCloud AI · backend (API JSON)', (string) config('app.version')))->setDescription(<<<'MD'
            Aplicación web principal y BFF (*Backend for Frontend*): atiende al navegador, gestiona la sesión,
            los usuarios y los roles, y compone las pantallas con los datos de los microservicios. Casi toda su
            interfaz son páginas web; este contrato documenta sus endpoints JSON.

            **Autenticación.** El tipo de cambio es público. Aceptar una propuesta exige la sesión del turista
            (cookie) y el token CSRF en la cabecera `X-CSRF-TOKEN`, que la página entrega en
            `<meta name="csrf-token">`.

            **Versionado.** La versión sigue versionado semántico; los cambios compatibles no cambian la ruta.
            MD));

        $openApi->servers = [
            (new Server('http://localhost:8080/api'))->setDescription('Gateway de docker-compose'),
            (new Server('http://localhost:8000/api'))->setDescription('Local, con php artisan serve'),
        ];

        $openApi->components->addSecurityScheme('sesion', SecurityScheme::apiKey('cookie', (string) config('session.cookie'))
            ->setDescription('Cookie de sesión de Laravel, obtenida al iniciar sesión en /login. Su nombre depende de APP_NAME.'));
        $openApi->components->addSecurityScheme('csrf', SecurityScheme::apiKey('header', 'X-CSRF-TOKEN')
            ->setDescription('Token CSRF de la sesión, publicado por cada página en <meta name="csrf-token">.'));
    }

    private function operacion(Operation $operacion, RouteInfo $ruta): void
    {
        if ($ruta->route->uri() !== self::RUTA_ACEPTAR) {
            $operacion->security = [];

            return;
        }

        $operacion->summary('Aceptar una propuesta de itinerario generada con IA');
        $operacion->description(<<<'MD'
            Recupera la propuesta de ai-service, completa los costos que el turista estimó para las visitas sin
            tarifa fija y la guarda como itinerario en itinerary-service. Es idempotente: repetir la aceptación de
            la misma propuesta devuelve el mismo itinerario.

            **Rol requerido:** `turista`, con la cuenta activa.
            MD);
        $operacion->addSecurity(new SecurityRequirement(['sesion' => [], 'csrf' => []]));

        $mensaje = fn (string $texto): Schema => Schema::fromType(
            (new ObjectType)->addProperty('message', new StringType)->setRequired(['message'])->examples([['message' => $texto]])
        );
        $respuestas = [
            401 => ['Sin sesión iniciada.', 'Unauthenticated.'],
            403 => ['El usuario no es turista o su cuenta está inactiva.', 'This action is unauthorized.'],
            404 => ['La propuesta no existe o no pertenece al turista.', 'Not Found'],
            419 => ['Falta el token CSRF o no es válido.', 'CSRF token mismatch.'],
            503 => ['ai-service o itinerary-service no están disponibles.', 'El servicio de IA no está disponible.'],
        ];
        foreach ($respuestas as $codigo => [$descripcion, $ejemplo]) {
            $operacion->addResponse(Response::make($codigo)->setDescription($descripcion)->setContent('application/json', $mensaje($ejemplo)));
        }
    }
}
