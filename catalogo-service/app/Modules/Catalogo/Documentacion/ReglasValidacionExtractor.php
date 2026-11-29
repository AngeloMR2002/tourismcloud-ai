<?php

namespace App\Modules\Catalogo\Documentacion;

use App\Modules\Atractivos\Services\CargasAtractivo;
use App\Modules\Atractivos\Services\ValidadorAtractivo;
use App\Modules\Establecimientos\Services\CargasEstablecimiento;
use App\Modules\Establecimientos\Services\ValidadorEstablecimiento;
use App\Modules\Rutas\Services\CargasRuta;
use App\Modules\Rutas\Services\ValidadorRuta;
use App\Modules\Valoraciones\Services\EscrituraValoraciones;
use Dedoc\Scramble\Support\Generator\TypeTransformer;
use Dedoc\Scramble\Support\OperationExtensions\ParameterExtractor\ParameterExtractor;
use Dedoc\Scramble\Support\OperationExtensions\RulesExtractor\GeneratesParametersFromRules;
use Dedoc\Scramble\Support\OperationExtensions\RulesExtractor\ParametersExtractionResult;
use Dedoc\Scramble\Support\RouteInfo;

/**
 * Documenta los cuerpos de las escrituras del catálogo a partir de las reglas reales de sus validadores.
 * El catálogo valida en sus servicios (no en FormRequest), donde Scramble no puede leer las reglas: este
 * extractor se las entrega, de modo que el contrato OpenAPI no repite las reglas y no se desactualiza.
 *
 * Las actividades no están aquí: validan imperativamente y sus reglas describen los datos ya normalizados,
 * no la entrada; se documentan con atributos en OperadorActividadController.
 */
final class ReglasValidacionExtractor implements ParameterExtractor
{
    use GeneratesParametersFromRules;

    public function __construct(private TypeTransformer $openApiTransformer) {}

    public function handle(RouteInfo $routeInfo, array $parameterExtractionResults): array
    {
        $reglas = $this->reglasDe(strtoupper($routeInfo->method).' '.$routeInfo->route->uri());
        if ($reglas === null) {
            return $parameterExtractionResults;
        }

        $parameterExtractionResults[] = new ParametersExtractionResult(
            parameters: $this->makeParameters($reglas, $this->openApiTransformer, [], 'body'),
        );

        return $parameterExtractionResults;
    }

    /** @return array<string, mixed>|null */
    private function reglasDe(string $ruta): ?array
    {
        return match ($ruta) {
            'POST api/operador/atractivos' => app(ValidadorAtractivo::class)->reglas(true),
            'PATCH api/operador/atractivos/{id}' => app(ValidadorAtractivo::class)->reglas(false),
            'PATCH api/operador/atractivos/{id}/estado' => app(ValidadorAtractivo::class)->reglasEstado(),
            'POST api/operador/atractivos/{id}/imagenes' => app(ValidadorAtractivo::class)->reglasGaleria(),
            'POST api/operador/atractivos/cargas/{tipo}',
            'POST api/operador/atractivos/{id}/portada' => CargasAtractivo::REGLAS_IMAGEN,

            'POST api/proveedor/establecimientos' => app(ValidadorEstablecimiento::class)->reglas(true),
            'PATCH api/proveedor/establecimientos/{id}' => app(ValidadorEstablecimiento::class)->reglas(false),
            'PATCH api/proveedor/establecimientos/{id}/estado' => app(ValidadorEstablecimiento::class)->reglasEstado(),
            'POST api/proveedor/establecimientos/{id}/imagenes' => app(ValidadorEstablecimiento::class)->reglasGaleria(),
            'POST api/proveedor/establecimientos/cargas/{tipo}',
            'POST api/proveedor/establecimientos/{id}/portada' => CargasEstablecimiento::REGLAS_IMAGEN,

            'POST api/operador/rutas' => app(ValidadorRuta::class)->reglas(true),
            'PATCH api/operador/rutas/{id}' => app(ValidadorRuta::class)->reglas(false),
            'PATCH api/operador/rutas/{id}/estado' => app(ValidadorRuta::class)->reglasEstado(),
            'POST api/operador/rutas/cargas/portada' => CargasRuta::REGLAS_IMAGEN,

            'PUT api/usuario/valoraciones/{tipo}/{recursoId}' => EscrituraValoraciones::REGLAS,

            default => null,
        };
    }
}
