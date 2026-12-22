<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use App\Services\LlamadaServicio;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class LlamadaServicioTest extends TestCase
{
    private const URL = 'https://servicio.test/recurso';

    private const API_IA = 'https://ai.test/api/ia/admin/configuracion';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.resiliencia' => ['intentos' => 3, 'espera_base_ms' => 100, 'umbral' => 5, 'apertura_segundos' => 30]]);
        Sleep::fake();
        Http::preventStrayRequests();
    }

    public function test_reintenta_una_consulta_con_un_token_nuevo_en_cada_intento(): void
    {
        $this->comoAdministradorConIA();
        Http::fake([self::API_IA => Http::sequence()
            ->push(['error' => 'no disponible'], 503)
            ->push(['error' => 'no disponible'], 503)
            ->push(['data' => null, 'modelos_autorizados' => ['gemini' => [], 'openai' => []]])]);

        $this->get(route('admin.ia.configuracion.editar'))->assertOk();

        $jtis = Http::recorded()->map(fn (array $par): string => JWT::decode(
            substr($par[0]->header('Authorization')[0], 7), new Key(self::SECRETO_IA, 'HS256'))->jti)->all();
        $this->assertCount(3, $jtis);
        $this->assertCount(3, array_unique($jtis));
        Sleep::assertSleptTimes(2);
    }

    public function test_no_reintenta_escrituras(): void
    {
        Http::fake([self::URL => Http::response([], 503)]);

        $respuesta = LlamadaServicio::ejecutar('prueba', 'POST', fn () => Http::post(self::URL));

        $this->assertSame(503, $respuesta->status());
        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
    }

    public function test_no_reintenta_un_tiempo_de_espera_agotado(): void
    {
        $intentos = 0;
        $intento = function () use (&$intentos) {
            $intentos++;
            throw new ConnectionException('cURL error 28: Operation timed out after 10001 milliseconds');
        };

        $this->expectException(ConnectionException::class);
        try {
            LlamadaServicio::ejecutar('prueba', 'GET', $intento);
        } finally {
            $this->assertSame(1, $intentos);
        }
    }

    public function test_abre_el_circuito_tras_fallos_de_conexion_y_lo_prueba_al_vencer(): void
    {
        $intentos = 0;
        $caida = function () use (&$intentos) {
            $intentos++;
            throw new ConnectionException('cURL error 7: Failed to connect');
        };

        for ($i = 0; $i < 5; $i++) {
            $this->fallaConConexion(fn () => LlamadaServicio::ejecutar('prueba', 'GET', $caida));
        }
        $this->assertSame(15, $intentos);

        // Circuito abierto: falla al instante, sin llamar al servicio.
        $this->fallaConConexion(fn () => LlamadaServicio::ejecutar('prueba', 'GET', $caida));
        $this->assertSame(15, $intentos);

        // Pasado el tiempo de apertura se vuelve a probar; si responde, el circuito se cierra.
        $this->travel(31)->seconds();
        Http::fake([self::URL => Http::response(['ok' => true])]);
        $this->assertTrue(LlamadaServicio::ejecutar('prueba', 'GET', fn () => Http::get(self::URL))->json('ok'));
        $this->assertTrue(LlamadaServicio::ejecutar('prueba', 'GET', fn () => Http::get(self::URL))->json('ok'));
        Http::assertSentCount(2);
    }

    public function test_un_503_no_abre_el_circuito(): void
    {
        Http::fake([self::URL => Http::response([], 503)]);

        for ($i = 0; $i < 6; $i++) {
            LlamadaServicio::ejecutar('prueba', 'POST', fn () => Http::post(self::URL));
        }

        Http::assertSentCount(6);
    }

    public function test_el_cliente_responde_503_al_instante_con_el_circuito_abierto(): void
    {
        $this->comoAdministradorConIA();
        Http::fake([self::API_IA => Http::failedConnection()]);

        for ($i = 0; $i < 6; $i++) {
            $this->get(route('admin.ia.configuracion.editar'))->assertServiceUnavailable();
        }

        // 5 consultas fallidas con 3 intentos cada una; la sexta ya no llega a enviarse.
        Http::assertSentCount(15);
    }

    private function comoAdministradorConIA(): void
    {
        $this->withoutVite();
        $administrador = new Usuario(['rol' => 'administrador', 'estado' => 'activo', 'organizacion_id' => 1]);
        $administrador->forceFill(['id' => 5]);
        $administrador->setRelation('organizacion', new Organizacion(['estado' => 'activo']));
        $administrador->exists = true;
        $this->actingAs($administrador);
        config(['services.ai.url' => 'https://ai.test', 'services.ai.secreto' => self::SECRETO_IA]);
    }

    private function fallaConConexion(callable $llamada): void
    {
        try {
            $llamada();
            $this->fail('Se esperaba un fallo de conexión.');
        } catch (ConnectionException) {
            $this->addToAssertionCount(1);
        }
    }
}
