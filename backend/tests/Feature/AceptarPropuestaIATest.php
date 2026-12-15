<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AceptarPropuestaIATest extends TestCase
{
    public function test_requiere_aceptacion_y_envia_la_propuesta_guardada_con_identidad_firmada(): void
    {
        $id = '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6';
        $turista = new Usuario(['rol' => 'turista', 'estado' => 'activo']);
        $turista->forceFill(['id' => 42]);
        $turista->exists = true;
        config([
            'services.ai.url' => 'https://ai.test',
            'services.ai.secreto' => self::SECRETO_IA,
            'itinerary.url' => 'https://itinerary.test',
            'itinerary.secreto' => str_repeat('a', 32),
        ]);
        $destino = '7';
        $rutaFirmada = '/api/turista/itinerarios/propuestas/aceptar';
        Http::preventStrayRequests();
        Http::fake([
            'https://ai.test/api/ia/itinerarios/propuestas/'.$id => Http::response(['data' => [
                'destino_id' => $destino, 'presupuesto_maximo_aplicado' => null,
                'dias' => [['numero_dia' => 1, 'fecha' => '2026-12-10', 'items' => [
                    ['entidad_tipo' => 'establecimiento', 'entidad_id' => '8', 'costo_estimado' => null],
                    ['entidad_tipo' => 'atractivo', 'entidad_id' => '9', 'costo_estimado' => '20.00'],
                ]]],
            ]]),
            'https://itinerary.test'.$rutaFirmada => Http::response(['data' => ['id' => '30']], 201),
        ]);

        $ruta = '/api/ia/itinerarios/propuestas/'.$id.'/aceptar';
        $this->actingAs($turista)->postJson($ruta, ['aceptada' => false, 'nombre' => 'Viaje'])
            ->assertUnprocessable()->assertJsonValidationErrors('aceptada');
        Http::assertNothingSent();

        $headers = ['Cookie' => config('session.cookie').'=sesion'];
        $datos = ['aceptada' => true, 'nombre' => 'Viaje', 'destino_id' => 999];
        $estimacion = ['numero_dia' => 1, 'numero_visita' => 1, 'costo_estimado' => 50];

        $this->postJson($ruta, $datos + ['costos_estimados' => [$estimacion, $estimacion]], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('costos_estimados.1');
        $this->postJson($ruta, $datos + ['costos_estimados' => [array_replace($estimacion, ['numero_visita' => 2])]], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('costos_estimados.0');
        Http::assertNotSent(fn (Request $request): bool => $request->url() === 'https://itinerary.test'.$rutaFirmada);

        $this->postJson($ruta, $datos + ['costos_estimados' => [$estimacion]], $headers)
            ->assertOk()->assertJsonPath('data.id', '30');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://ai.test/api/ia/itinerarios/propuestas/'.$id
            && $this->afirmacionIA($request)?->sub === '42');
        Http::assertSent(function (Request $request) use ($id, $destino, $rutaFirmada): bool {
            if ($request->url() !== 'https://itinerary.test'.$rutaFirmada) {
                return false;
            }

            $token = substr($request->header('Authorization')[0], strlen('Bearer '));
            $identidad = JWT::decode($token, new Key(config('itinerary.secreto'), 'HS256'));

            return $identidad->sub === '42' && $identidad->target === $rutaFirmada
                && $request['propuesta_id'] === $id && $request['destino_id'] === $destino
                && $request['dias'][0]['items'][0]['costo_estimado'] === 50
                && $request['dias'][0]['items'][1]['costo_estimado'] === '20.00'
                && ! $request->hasHeader('Cookie') && ! isset($request['dias'][0]['numero_dia']);
        });
    }

    public function test_una_propuesta_que_ai_service_no_reconoce_como_propia_no_llega_a_itinerarios(): void
    {
        $id = '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6';
        $turista = new Usuario(['rol' => 'turista', 'estado' => 'activo']);
        $turista->forceFill(['id' => 43]);
        $turista->exists = true;
        config([
            'services.ai.url' => 'https://ai.test',
            'services.ai.secreto' => self::SECRETO_IA,
            'itinerary.url' => 'https://itinerary.test',
            'itinerary.secreto' => str_repeat('a', 32),
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://ai.test/*' => Http::response(['message' => 'Not Found'], 404)]);

        $this->actingAs($turista)->postJson('/api/ia/itinerarios/propuestas/'.$id.'/aceptar', ['aceptada' => true, 'nombre' => 'Viaje'])
            ->assertNotFound();

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://itinerary.test'));
    }
}
