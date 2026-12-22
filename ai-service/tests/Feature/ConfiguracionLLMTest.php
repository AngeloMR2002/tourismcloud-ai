<?php

namespace Tests\Feature;

use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConfiguracionLLMTest extends TestCase
{
    private const RUTA = '/api/ia/admin/configuracion';

    private const ADMINISTRADOR = ['rol' => 'administrador', 'org' => '1'];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ia.gemini' => ['clave' => 'secreto-gemini', 'modelo' => 'gemini-a', 'modelos_autorizados' => 'gemini-a, gemini-b'],
            'ia.openai' => ['clave' => 'secreto-openai', 'modelo' => 'openai-a'],
        ]);
        Http::preventStrayRequests();
    }

    public function test_solo_permite_al_administrador_leer_o_guardar(): void
    {
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldNotReceive('obtenerConfiguracionLLM');
        $repositorio->shouldNotReceive('guardarConfiguracionLLM');

        $this->getJson(self::RUTA)->assertUnauthorized();
        $this->enviarFirmado('GET', self::RUTA)->assertForbidden();
        $this->enviarFirmado('POST', self::RUTA, [])->assertForbidden();
        $this->enviarFirmado('GET', self::RUTA, afirmacion: [...self::ADMINISTRADOR, 'estado' => 'inactivo'])->assertForbidden();
        $this->enviarFirmado('GET', self::RUTA, afirmacion: ['rol' => 'operador_turistico', 'org' => '1'])->assertForbidden();
        $this->enviarFirmado('GET', self::RUTA, afirmacion: ['rol' => 'administrador_plataforma', 'org' => '1'])->assertUnauthorized();
    }

    public function test_rechaza_modelos_no_autorizados_y_persiste_solo_datos_operativos(): void
    {
        $datos = ['proveedor' => 'gemini', 'respaldo' => null, 'modelos' => ['gemini' => 'gemini-b', 'openai' => null]];
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('guardarConfiguracionLLM')->once()->with($datos);
        $repositorio->shouldReceive('obtenerConfiguracionLLM')->once()->andReturn($datos);

        $this->enviarFirmado('POST', self::RUTA, array_replace($datos, ['respaldo' => 'gemini', 'modelos' => ['gemini' => 'no-autorizado', 'openai' => null]]), self::ADMINISTRADOR)
            ->assertUnprocessable()->assertJsonValidationErrors(['respaldo', 'modelos.gemini']);
        $this->enviarFirmado('POST', self::RUTA, array_replace($datos, ['respaldo' => 'openai']), self::ADMINISTRADOR)
            ->assertUnprocessable()->assertJsonValidationErrors('modelos.openai');
        $this->enviarFirmado('POST', self::RUTA, $datos + ['clave' => 'ignorar'], self::ADMINISTRADOR)->assertOk()->assertExactJson(['data' => $datos]);
        $this->enviarFirmado('GET', self::RUTA, afirmacion: self::ADMINISTRADOR)->assertOk()->assertExactJson([
            'data' => $datos, 'modelos_autorizados' => ['gemini' => ['gemini-a', 'gemini-b'], 'openai' => ['openai-a']],
        ]);
    }

    public function test_el_administrador_de_la_empresa_gestiona_la_configuracion(): void
    {
        $datos = ['proveedor' => 'gemini', 'respaldo' => null, 'modelos' => ['gemini' => 'gemini-a', 'openai' => null]];
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('obtenerConfiguracionLLM')->once()->andReturn($datos);

        $this->enviarFirmado('GET', self::RUTA, afirmacion: self::ADMINISTRADOR)->assertOk()->assertJsonPath('data', $datos);
    }
}
