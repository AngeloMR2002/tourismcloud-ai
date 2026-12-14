<?php

namespace Tests;

use App\Services\DirectorioEmpresas;
use App\Services\EmpresaPortal;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use stdClass;

abstract class TestCase extends BaseTestCase
{
    protected const SECRETO_IA = 'secreto-de-pruebas-para-ai-service-0123456789';

    /**
     * Devuelve la afirmación enviada a ai-service si está firmada para su audiencia, ligada al
     * método, la ruta y el cuerpo de la petición, y sin reenviar la cookie de sesión.
     */
    protected function afirmacionIA(Request $peticion): ?stdClass
    {
        $cabecera = $peticion->header('Authorization')[0] ?? '';
        if (! str_starts_with($cabecera, 'Bearer ') || $peticion->hasHeader('Cookie')) {
            return null;
        }

        $afirmacion = JWT::decode(substr($cabecera, strlen('Bearer ')), new Key(self::SECRETO_IA, 'HS256'));
        $ruta = parse_url($peticion->url(), PHP_URL_PATH);

        return $afirmacion->aud === 'tourismcloud-ai' && $afirmacion->method === $peticion->method()
            && $afirmacion->target === $ruta && $afirmacion->body_sha256 === hash('sha256', $peticion->body())
            ? $afirmacion : null;
    }

    /** Portal de la empresa de prueba de las suites sin base de datos (sin consultar organizaciones). */
    protected const string PORTAL_PRUEBA = '/e/antonella-tours';

    /** Sustituye el directorio de empresas por uno fijo, para las suites que prohíben consultar la base. */
    protected function usarPortalDePrueba(?EmpresaPortal $empresa = null): EmpresaPortal
    {
        $empresa ??= new EmpresaPortal(1, 'antonella-tours', 'Antonella Tours', null, 'es', null, null, null, null);
        $this->app->instance(DirectorioEmpresas::class, new class(collect([$empresa])) extends DirectorioEmpresas
        {
            /** @param Collection<int, EmpresaPortal> $empresas */
            public function __construct(private readonly Collection $empresas) {}

            public function activas(): Collection
            {
                return $this->empresas;
            }

            public function olvidar(): void {}
        });

        URL::defaults(['empresa' => $empresa->slug]);

        return $empresa;
    }
}
