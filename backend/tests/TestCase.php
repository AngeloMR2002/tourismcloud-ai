<?php

namespace Tests;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Request;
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
}
