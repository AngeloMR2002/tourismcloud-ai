<?php

namespace Tests;

use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;

abstract class TestCase extends BaseTestCase
{
    protected const SECRETO_IDENTIDAD = 'secreto-de-pruebas-para-identidad-ai-0123456789';

    /** @var array<string, true> */
    private array $afirmacionesUsadas = [];

    /**
     * Firma la petición como lo hace el backend y la envía con el cuerpo exacto que se firmó.
     *
     * @param  array<string, mixed>|null  $datos
     * @param  array<string, mixed>  $afirmacion  Afirmaciones que reemplazan a las predeterminadas
     */
    protected function enviarFirmado(string $metodo, string $ruta, ?array $datos = null, array $afirmacion = [], ?string $token = null): TestResponse
    {
        $cuerpo = $datos === null ? '' : json_encode((object) $datos, JSON_THROW_ON_ERROR);
        $token ??= $this->tokenIdentidad($metodo, $ruta, $cuerpo, $afirmacion);
        $this->permitirRegistroDeAfirmaciones();

        return $this->call($metodo, $ruta, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ], content: $cuerpo);
    }

    /** @param  array<string, mixed>  $afirmacion */
    protected function tokenIdentidad(string $metodo, string $ruta, string $cuerpo = '', array $afirmacion = []): string
    {
        config(['identidad_firmada.secreto' => self::SECRETO_IDENTIDAD]);
        $ahora = time();

        return JWT::encode(array_replace([
            'ver' => 1,
            'iss' => 'tourismcloud-monolito',
            'aud' => 'tourismcloud-ai',
            'sub' => '42',
            'rol' => 'turista',
            'estado' => 'activo',
            'org' => '7',
            'iat' => $ahora,
            'exp' => $ahora + 30,
            'jti' => bin2hex(random_bytes(16)),
            'method' => $metodo,
            'target' => $ruta,
            'content_type' => 'application/json',
            'body_sha256' => hash('sha256', $cuerpo),
        ], $afirmacion), self::SECRETO_IDENTIDAD, 'HS256', 'ai-v1', ['typ' => 'tourismcloud-admin+jwt']);
    }

    /** Sustituye el registro de Firestore por uno en memoria que conserva la detección de reutilización. */
    private function permitirRegistroDeAfirmaciones(): void
    {
        $repositorio = $this->app->make(SolicitudIARepository::class);
        if (! $repositorio instanceof MockInterface) {
            $repositorio = $this->mock(SolicitudIARepository::class);
        }

        $repositorio->shouldReceive('registrarAfirmacionUsada')->andReturnUsing(function (string $clave): bool {
            if (isset($this->afirmacionesUsadas[$clave])) {
                return false;
            }

            return $this->afirmacionesUsadas[$clave] = true;
        });
    }
}
