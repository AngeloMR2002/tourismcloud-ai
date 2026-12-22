<?php

namespace Tests\Feature;

use App\Modules\GeneracionItinerarios\Contracts\LLMException;
use App\Modules\GeneracionItinerarios\Services\HistorialGeneracion;
use App\Modules\GeneracionItinerarios\Services\LLMSelectorService;
use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LLMSelectorServiceTest extends TestCase
{
    private const GEMINI = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent';

    private const OPENAI = 'https://api.openai.com/v1/responses';

    private const RESULTADO = [
        'resumen' => 'Viaje a Cusco', 'intereses' => ['naturaleza'], 'preferencias' => [], 'explicacion' => 'Prioriza caminatas.',
        'destino' => 'Cusco', 'fecha_inicio' => null, 'fecha_fin' => null, 'dias' => null, 'presupuesto_maximo' => null, 'jornada_preferida' => null, 'max_visitas_por_dia' => null,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ia.proveedor' => 'gemini', 'ia.respaldo' => 'openai',
            'ia.gemini' => ['clave' => 'clave-gemini-prueba', 'modelo' => 'gemini-test'],
            'ia.openai' => ['clave' => 'clave-openai-prueba', 'modelo' => 'openai-test'],
        ]);
        Http::preventStrayRequests();
        $this->mock(SolicitudIARepository::class)->shouldReceive('obtenerConfiguracionLLM')->byDefault()->andReturnNull();
    }

    public function test_gemini_devuelve_el_esquema_comun_sin_invocar_el_respaldo(): void
    {
        Http::fake([self::GEMINI => Http::response(['candidates' => [[
            'finishReason' => 'STOP',
            'content' => ['parts' => [
                ['text' => 'razonamiento interno', 'thought' => true],
                ['text' => json_encode(self::RESULTADO)],
            ]],
        ]]])]);

        $respuesta = app(LLMSelectorService::class)->generar('Interpreta el viaje.', ['indicaciones' => 'Quiero caminar.']);

        self::assertSame(['proveedor' => 'gemini', 'resultado' => self::RESULTADO], $respuesta);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-goog-api-key', 'clave-gemini-prueba')
            && $request['systemInstruction']['parts'][0]['text'] === 'Interpreta el viaje.'
            && $request['generationConfig']['responseJsonSchema']['required'] === array_keys(self::RESULTADO));
    }

    public function test_usa_openai_si_el_principal_entrega_un_esquema_invalido(): void
    {
        Http::fake([
            self::GEMINI => Http::response(['candidates' => [[
                'finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{"resumen":"incompleto"}']]],
            ]]]),
            self::OPENAI => $this->respuestaOpenAI(['type' => 'output_text', 'text' => json_encode(self::RESULTADO)]),
        ]);

        $respuesta = app(LLMSelectorService::class)->generar('Interpreta el viaje.', ['indicaciones' => 'Quiero caminar.']);

        self::assertSame(['proveedor' => 'openai', 'resultado' => self::RESULTADO], $respuesta);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::OPENAI
            && $request->hasHeader('Authorization', 'Bearer clave-openai-prueba')
            && $request['text']['format']['strict'] === true
            && $request['text']['format']['schema']['required'] === array_keys(self::RESULTADO)
            && $request['store'] === false);
    }

    public function test_registra_los_tokens_de_cada_intento_aunque_la_respuesta_se_descarte(): void
    {
        Http::fake([
            self::GEMINI => Http::response(['candidates' => [[
                'finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{"resumen":"incompleto"}']]],
            ]], 'usageMetadata' => ['promptTokenCount' => 900, 'candidatesTokenCount' => 20, 'thoughtsTokenCount' => 300]]),
            self::OPENAI => $this->respuestaOpenAI(['type' => 'output_text', 'text' => json_encode(self::RESULTADO)])
                + ['usage' => ['input_tokens' => 700, 'output_tokens' => 260, 'output_tokens_details' => ['reasoning_tokens' => 200]]],
        ]);
        $historial = new HistorialGeneracion;

        app(LLMSelectorService::class)->generar('Interpreta el viaje.', ['indicaciones' => 'Quiero caminar.'], $historial);

        $datos = $historial->datos();
        self::assertSame([
            ['entrada' => 900, 'salida' => 20, 'razonamiento' => 300],
            ['entrada' => 700, 'salida' => 60, 'razonamiento' => 200],
        ], array_column($datos['intentos_llm'], 'tokens'));
        self::assertSame(['entrada' => 1600, 'salida' => 80, 'razonamiento' => 500, 'llamadas_con_consumo' => 2], $datos['tokens_llm']);
    }

    public function test_un_rechazo_de_contenido_detiene_el_respaldo(): void
    {
        config(['ia.proveedor' => 'openai', 'ia.respaldo' => 'gemini']);
        Http::fake([self::OPENAI => $this->respuestaOpenAI(['type' => 'refusal', 'refusal' => 'Bloqueado'])]);

        try {
            app(LLMSelectorService::class)->generar('Interpreta el viaje.', []);
            self::fail('Se esperaba un rechazo de contenido.');
        } catch (LLMException $error) {
            self::assertSame('contenido_rechazado', $error->motivo);
            self::assertFalse($error->permiteRespaldo);
        }

        Http::assertSentCount(1);
    }

    public function test_respeta_el_modelo_guardado_y_el_respaldo_deshabilitado(): void
    {
        config(['ia.openai.modelos_autorizados' => 'openai-test,openai-alternativo']);
        app(SolicitudIARepository::class)->shouldReceive('obtenerConfiguracionLLM')->once()->andReturn([
            'proveedor' => 'openai', 'respaldo' => null,
            'modelos' => ['gemini' => null, 'openai' => 'openai-alternativo'],
        ]);
        Http::fake([self::OPENAI => Http::response([], 429)]);

        try {
            app(LLMSelectorService::class)->generar('Interpreta el viaje.', []);
            self::fail('Se esperaba un error de límite.');
        } catch (LLMException $error) {
            self::assertSame('limite', $error->motivo);
            self::assertFalse($error->permiteAlternativaDeterminista);
        }

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['model'] === 'openai-alternativo');
    }

    public function test_un_respaldo_sin_configurar_permite_la_alternativa_determinista(): void
    {
        config(['ia.openai' => ['clave' => null, 'modelo' => null]]);
        Http::fake([self::GEMINI => Http::response([], 503)]);

        try {
            app(LLMSelectorService::class)->generar('Interpreta el viaje.', []);
            self::fail('Se esperaba un error de configuración del respaldo.');
        } catch (LLMException $error) {
            self::assertSame('sin_configuracion', $error->motivo);
            self::assertTrue($error->permiteAlternativaDeterminista);
        }

        Http::assertSentCount(1);
    }

    public function test_un_principal_sin_configurar_no_activa_ninguna_alternativa(): void
    {
        config(['ia.gemini.clave' => null]);
        Http::fake();

        try {
            app(LLMSelectorService::class)->generar('Interpreta el viaje.', []);
            self::fail('Se esperaba un error de configuración del principal.');
        } catch (LLMException $error) {
            self::assertSame('sin_configuracion', $error->motivo);
            self::assertFalse($error->permiteAlternativaDeterminista);
        }

        Http::assertNothingSent();
    }

    public function test_un_fallo_de_autenticacion_no_activa_el_respaldo(): void
    {
        Http::fake([self::GEMINI => Http::response([], 401)]);

        try {
            app(LLMSelectorService::class)->generar('Interpreta el viaje.', []);
            self::fail('Se esperaba un error de autenticación.');
        } catch (LLMException $error) {
            self::assertSame('autenticacion', $error->motivo);
            self::assertFalse($error->permiteRespaldo);
            self::assertFalse($error->permiteAlternativaDeterminista);
        }

        Http::assertSentCount(1);
    }

    private function respuestaOpenAI(array $parte): array
    {
        return ['status' => 'completed', 'output' => [
            ['type' => 'reasoning'],
            ['type' => 'message', 'role' => 'assistant', 'content' => [$parte]],
        ]];
    }
}
