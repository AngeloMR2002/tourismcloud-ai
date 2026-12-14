<?php

namespace Tests\Feature;

use App\Auth\IdentidadVerificada;
use App\Services\ConsultaCatalogo;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConsultaCatalogoTest extends TestCase
{
    public function test_consulta_por_http_solo_si_el_host_del_catalogo_es_interno_declarado(): void
    {
        config([
            'catalogo.url' => 'http://catalogo:8001',
            'catalogo.secreto' => str_repeat('c', 32),
            'identidad_firmada.secreto' => str_repeat('i', 32),
        ]);
        $url = 'http://catalogo:8001/api/consulta-catalogo/categoria';
        Http::preventStrayRequests();
        Http::fake([$url => Http::response(['data' => [
            'data' => [['id' => '3', 'nombre' => 'Cultura']], 'current_page' => 1, 'last_page' => 1,
        ]])]);
        $identidad = new IdentidadVerificada('4', 'turista', 'activo', '2');

        try {
            app(ConsultaCatalogo::class)->buscar('categoria', [], $identidad);
            $this->fail('Se esperaba un origen no permitido.');
        } catch (HttpResponseException $error) {
            $this->assertSame(503, $error->getResponse()->getStatusCode());
        }
        Http::assertNothingSent();

        config(['services.http_internos' => ['catalogo']]);
        $this->assertSame([['id' => '3', 'nombre' => 'Cultura']], app(ConsultaCatalogo::class)->buscar('categoria', [], $identidad)->values()->all());
        Http::assertSent(function (Request $peticion) use ($url): bool {
            $token = substr($peticion->header('Authorization')[0] ?? '', 7);
            $afirmacion = JWT::decode($token, new Key(str_repeat('c', 32), 'HS256'));

            return $peticion->url() === $url && $afirmacion->org === '2' && $afirmacion->sub === '4';
        });
    }
}
