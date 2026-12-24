<?php

namespace Tests\Feature;

use App\Services\OrigenServicio;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrigenServicioTest extends TestCase
{
    #[DataProvider('casos')]
    public function test_decide_cuando_se_permite_http_sin_cifrar(string $entorno, array $internos, ?string $host, bool $esperado): void
    {
        $this->app['env'] = $entorno;
        config(['services.http_internos' => $internos]);

        $this->assertSame($esperado, OrigenServicio::permiteHttp($host));
    }

    /** @return array<string, array{string, list<string>, ?string, bool}> */
    public static function casos(): array
    {
        return [
            'loopback en local' => ['local', [], '127.0.0.1', true],
            'loopback en producción' => ['production', [], 'localhost', false],
            'host interno declarado en producción' => ['production', ['catalogo'], 'catalogo', true],
            'host interno sin distinguir mayúsculas' => ['production', ['catalogo'], 'CATALOGO', true],
            'host no declarado' => ['local', ['catalogo'], 'ai.example.com', false],
            'lista vacía por defecto' => ['local', [], 'catalogo', false],
            'host ausente' => ['local', ['catalogo'], null, false],
        ];
    }
}
