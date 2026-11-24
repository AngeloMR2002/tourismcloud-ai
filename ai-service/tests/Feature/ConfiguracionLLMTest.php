<?php

namespace Tests\Feature;

use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConfiguracionLLMTest extends TestCase
{
    private const RUTA = '/api/ia/admin/configuracion';

    private const HEADERS = ['Cookie' => 'sesion_backend=prueba'];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.contexto_turistico.backend_url' => 'https://backend.test',
            'services.contexto_turistico.backend_cookie' => 'sesion_backend',
            'ia.gemini' => ['clave' => 'secreto-gemini', 'modelo' => 'gemini-a', 'modelos_autorizados' => 'gemini-a, gemini-b'],
            'ia.openai' => ['clave' => 'secreto-openai', 'modelo' => 'openai-a'],
        ]);
        Http::preventStrayRequests();
    }

    public function test_solo_permite_al_administrador_leer_o_guardar(): void
    {
        Http::fake(['https://backend.test/*' => Http::response([], 403)]);
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldNotReceive('obtenerConfiguracionLLM');
        $repositorio->shouldNotReceive('guardarConfiguracionLLM');

        $this->getJson(self::RUTA)->assertUnauthorized();
        $this->getJson(self::RUTA, self::HEADERS)->assertForbidden();
        $this->postJson(self::RUTA, [], self::HEADERS)->assertForbidden();
    }

    public function test_rechaza_modelos_no_autorizados_y_persiste_solo_datos_operativos(): void
    {
        Http::fake(['https://backend.test/*' => Http::response(['data' => ['usuario_id' => '42', 'rol' => 'administrador']])]);
        $datos = ['proveedor' => 'gemini', 'respaldo' => null, 'modelos' => ['gemini' => 'gemini-b', 'openai' => null]];
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('guardarConfiguracionLLM')->once()->with($datos);
        $repositorio->shouldReceive('obtenerConfiguracionLLM')->once()->andReturn($datos);

        $this->postJson(self::RUTA, array_replace($datos, ['respaldo' => 'gemini', 'modelos' => ['gemini' => 'no-autorizado', 'openai' => null]]), self::HEADERS)
            ->assertUnprocessable()->assertJsonValidationErrors(['respaldo', 'modelos.gemini']);
        $this->postJson(self::RUTA, array_replace($datos, ['respaldo' => 'openai']), self::HEADERS)
            ->assertUnprocessable()->assertJsonValidationErrors('modelos.openai');
        $this->postJson(self::RUTA, $datos + ['clave' => 'ignorar'], self::HEADERS)->assertOk()->assertExactJson(['data' => $datos]);
        $this->getJson(self::RUTA, self::HEADERS)->assertOk()->assertExactJson([
            'data' => $datos, 'modelos_autorizados' => ['gemini' => ['gemini-a', 'gemini-b'], 'openai' => ['openai-a']],
        ]);
    }
}
