<?php

namespace App\Modules\Itinerarios\Documentacion;

use App\Modules\Itinerarios\Services\AceptarPropuestaIA;
use Dedoc\Scramble\Support\Generator\TypeTransformer;
use Dedoc\Scramble\Support\OperationExtensions\ParameterExtractor\ParameterExtractor;
use Dedoc\Scramble\Support\OperationExtensions\RulesExtractor\GeneratesParametersFromRules;
use Dedoc\Scramble\Support\OperationExtensions\RulesExtractor\ParametersExtractionResult;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Documenta el cuerpo de la aceptación de propuestas a partir de las reglas reales de AceptarPropuestaIA,
 * que valida dentro del servicio (donde Scramble no puede leerlas). Solo se usa al generar el contrato OpenAPI.
 */
final class ReglasValidacionExtractor implements ParameterExtractor
{
    use GeneratesParametersFromRules;

    public function __construct(private TypeTransformer $openApiTransformer) {}

    public function handle(RouteInfo $routeInfo, array $parameterExtractionResults): array
    {
        if (strtoupper($routeInfo->method).' '.$routeInfo->route->uri() !== 'POST api/ia/itinerarios/propuestas/{id}/aceptar') {
            return $parameterExtractionResults;
        }

        $parameterExtractionResults[] = new ParametersExtractionResult(
            parameters: $this->makeParameters(AceptarPropuestaIA::REGLAS, $this->openApiTransformer, [], 'body'),
        );

        return $parameterExtractionResults;
    }
}
