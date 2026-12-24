<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class IdentificadorPeticionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->usarPortalDePrueba();

        config(['catalogo.url' => 'https://catalogo.test', 'itinerary.url' => 'http://itinerary:8080']);
        Route::get('/prueba-identificador', function () {
            Http::get('https://catalogo.test/api/catalogo/destinos');
            Http::get('http://itinerary:8080/up');
            Http::get('https://catalogo.test:8443/otro-servicio');
            Http::get('https://api.openai.com/v1/models');

            return response()->json(['request_id' => Context::get('request_id')]);
        });
    }

    public function test_reenvia_el_identificador_del_gateway_solo_a_los_servicios_internos(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://catalogo.test/*' => Http::response(),
            'http://itinerary:8080/*' => Http::response(),
            'https://catalogo.test:8443/*' => Http::response(),
            'https://api.openai.com/*' => Http::response(),
        ]);

        $this->get('/prueba-identificador', ['X-Request-ID' => 'a1b2c3d4e5f6-gateway'])
            ->assertOk()
            ->assertHeader('X-Request-ID', 'a1b2c3d4e5f6-gateway')
            ->assertJsonPath('request_id', 'a1b2c3d4e5f6-gateway');

        $conIdentificador = Http::recorded()
            ->filter(fn (array $par): bool => $par[0]->header('X-Request-ID') === ['a1b2c3d4e5f6-gateway'])
            ->map(fn (array $par): string => $par[0]->url())->values()->all();
        $this->assertSame(['https://catalogo.test/api/catalogo/destinos', 'http://itinerary:8080/up'], $conIdentificador);
        Http::assertSent(fn (Request $peticion): bool => str_starts_with($peticion->url(), 'https://api.openai.com/')
            && ! $peticion->hasHeader('X-Request-ID'));
    }

    public function test_reemplaza_un_identificador_ausente_o_invalido_por_uno_generado(): void
    {
        Http::fake();

        foreach ([[], ['X-Request-ID' => '<script>alert(1)</script>'], ['X-Request-ID' => 'corto']] as $cabeceras) {
            $respuesta = $this->get('/prueba-identificador', $cabeceras)->assertOk();

            $generado = $respuesta->headers->get('X-Request-ID');
            $this->assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $generado);
            $respuesta->assertJsonPath('request_id', $generado);
        }
    }
}
