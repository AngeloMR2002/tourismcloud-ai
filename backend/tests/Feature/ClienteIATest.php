<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClienteIATest extends TestCase
{
    private const API = 'https://ai.test/api/ia/admin/configuracion';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config([
            'services.ai.url' => 'https://ai.test',
            'services.ai.secreto' => self::SECRETO_IA,
            'itinerary.secreto' => str_repeat('i', 32),
            'catalogo.identidad.secreto' => str_repeat('c', 32),
        ]);
    }

    public function test_responde_503_si_la_ia_rechaza_la_firma_del_backend(): void
    {
        Http::preventStrayRequests();
        Http::fake([self::API => Http::response(['error' => ['codigo' => 'identidad_no_autenticada']], 401)]);

        $this->actingAs($this->administrador())->get(route('admin.ia.configuracion.editar'))
            ->assertServiceUnavailable();
    }

    public function test_llama_por_http_solo_a_un_host_interno_declarado(): void
    {
        $api = 'http://ai:8003/api/ia/admin/configuracion';
        config(['services.ai.url' => 'http://ai:8003']);
        Http::preventStrayRequests();
        Http::fake([$api => Http::response(['data' => null, 'modelos_autorizados' => ['gemini' => [], 'openai' => []]])]);
        $this->actingAs($this->administrador());

        $this->get(route('admin.ia.configuracion.editar'))->assertServiceUnavailable();
        Http::assertNothingSent();

        config(['services.http_internos' => ['ai']]);
        $this->get(route('admin.ia.configuracion.editar'))->assertOk();
        Http::assertSent(fn ($peticion): bool => $peticion->url() === $api);
    }

    #[DataProvider('secretosInvalidos')]
    public function test_no_contacta_a_la_ia_con_un_secreto_invalido_o_reutilizado(string $secreto): void
    {
        config(['services.ai.secreto' => $secreto]);
        Http::preventStrayRequests();
        Http::fake([self::API => Http::response(['data' => null, 'modelos_autorizados' => []])]);

        $this->actingAs($this->administrador())->get(route('admin.ia.configuracion.editar'))
            ->assertServiceUnavailable();
        Http::assertNothingSent();
    }

    /** @return array<string, array{string}> */
    public static function secretosInvalidos(): array
    {
        return [
            'demasiado corto' => ['corto'],
            'igual al de itinerary-service' => [str_repeat('i', 32)],
            'igual al del catálogo' => [str_repeat('c', 32)],
        ];
    }

    private function administrador(): Usuario
    {
        $administrador = new Usuario(['rol' => 'administrador', 'estado' => 'activo', 'organizacion_id' => 1]);
        $administrador->forceFill(['id' => 5]);
        $administrador->setRelation('organizacion', new Organizacion(['estado' => 'activo']));
        $administrador->exists = true;

        return $administrador;
    }
}
