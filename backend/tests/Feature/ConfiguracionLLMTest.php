<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Organizacion;
use Database\Factories\UserFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConfiguracionLLMTest extends TestCase
{
    public function test_el_panel_esta_restringido_y_envia_solo_los_campos_operativos(): void
    {
        $this->withoutVite();
        config(['services.ai.url' => 'https://ai.test', 'services.ai.secreto' => self::SECRETO_IA]);
        $api = 'https://ai.test/api/ia/admin/configuracion';
        $datos = ['proveedor' => 'gemini', 'respaldo' => null, 'modelos' => ['gemini' => 'gemini-a', 'openai' => null]];
        Http::preventStrayRequests();
        Http::fake([$api => Http::response([
            'data' => $datos, 'modelos_autorizados' => ['gemini' => ['gemini-a'], 'openai' => []],
        ])]);
        $ruta = route('admin.ia.configuracion.editar');
        $headers = ['Cookie' => config('session.cookie').'=sesion'];
        $turista = UserFactory::new()->make(['rol' => 'turista', 'estado' => 'activo']);
        $this->actingAs($turista)->get($ruta, $headers)->assertForbidden();
        $this->post($ruta, $datos, $headers)->assertForbidden();
        Http::assertNothingSent();

        $administrador = UserFactory::new()->make(['rol' => 'administrador', 'estado' => 'activo', 'organizacion_id' => 1]);
        $administrador->forceFill(['id' => 5]);
        $administrador->setRelation('organizacion', new Organizacion(['estado' => 'activo']));
        $administrador->exists = true;
        $this->actingAs($administrador)->get($ruta, $headers)->assertOk()
            ->assertSee('Configuración de IA')->assertSee('gemini-a')->assertSee('Deshabilitado');
        $this->post($ruta, $datos + ['OPENAI_API_KEY' => 'ignorar'], $headers)
            ->assertRedirect($ruta)->assertSessionHas('exito');
        Http::assertSent(fn (Request $request): bool => $request->url() === $api
            && $request->method() === 'POST' && $request->data() === $datos
            && $this->afirmacionIA($request)?->rol === 'administrador');
    }
}
