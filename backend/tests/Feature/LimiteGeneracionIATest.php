<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LimiteGeneracionIATest extends TestCase
{
    use RefreshDatabase;

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql' || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Estas pruebas requieren PostgreSQL y una base exclusiva cuyo nombre termine en _test.');
        }
    }

    private const GENERAR = 'https://ai.test/api/ia/itinerarios/generar';

    private const DATOS = ['destino_id' => '4', 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10'];

    protected function setUp(): void
    {
        parent::setUp();

        // Plan Pro: estas pruebas generan más propuestas que la cuota semanal del plan Gratis.
        $turista = (new Usuario)->forceFill(UserFactory::new()->raw([
            'id' => 42, 'rol' => 'turista', 'estado' => 'activo', 'plan' => 'pro', 'plan_vence_el' => now()->addMonth()->toDateString(),
        ]));
        $turista->save();
        $this->actingAs($turista);
        config([
            'services.ai.url' => 'https://ai.test',
            'services.ai.secreto' => self::SECRETO_IA,
            'services.ai.generaciones_por_minuto' => 3,
            'services.ai.generaciones_por_hora' => 20,
            'itinerary.url' => 'https://itinerary.test',
            'itinerary.secreto' => str_repeat('i', 32),
        ]);
        Http::preventStrayRequests();
    }

    public function test_rechaza_la_cuarta_generacion_del_minuto_sin_llamar_a_la_ia(): void
    {
        $this->freezeTime();
        $this->simularServicios(Http::response(['solicitud_id' => '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6', 'resultado' => ['dias' => []]], 201));

        for ($i = 0; $i < 3; $i++) {
            $this->post(route('itinerarios.personalizado.generar'), self::DATOS)->assertSessionHasNoErrors();
        }
        $this->post(route('itinerarios.personalizado.generar'), self::DATOS)->assertSessionHasErrors([
            'generacion' => 'Alcanzaste el límite de propuestas generadas. Podrás pedir otra en 60 segundos.',
        ]);

        $this->assertSame(3, $this->generacionesEnviadas());
    }

    public function test_rechaza_una_generacion_mientras_otra_del_mismo_turista_esta_en_curso(): void
    {
        $this->simularServicios(Http::response(['solicitud_id' => '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6', 'resultado' => ['dias' => []]], 201));
        $enCurso = Cache::lock('ia-generacion:en-curso:42', 120);
        $enCurso->get();

        $this->post(route('itinerarios.personalizado.generar'), self::DATOS)->assertSessionHasErrors([
            'generacion' => 'Ya estamos generando tu propuesta. Espera a que termine antes de pedir otra.',
        ]);
        $this->assertSame(0, $this->generacionesEnviadas());

        $enCurso->release();
        $this->post(route('itinerarios.personalizado.generar'), self::DATOS)->assertSessionHasNoErrors();
        $this->assertSame(1, $this->generacionesEnviadas());
    }

    public function test_libera_la_generacion_en_curso_aunque_la_ia_falle(): void
    {
        $this->simularServicios(Http::sequence()
            ->push(['error' => 'no disponible'], 503)
            ->push(['solicitud_id' => '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6', 'resultado' => ['dias' => []]], 201));

        $this->post(route('itinerarios.personalizado.generar'), self::DATOS)->assertServiceUnavailable();
        $this->post(route('itinerarios.personalizado.generar'), self::DATOS)->assertSessionHasNoErrors();

        $this->assertSame(2, $this->generacionesEnviadas());
    }

    public function test_informa_el_limite_propio_de_la_ia_como_429(): void
    {
        $this->simularServicios(Http::response(['message' => 'Too Many Attempts.'], 429));

        $this->post(route('itinerarios.personalizado.generar'), self::DATOS)->assertStatus(429);
    }

    private function simularServicios($respuestaGeneracion): void
    {
        Http::fake([
            'https://itinerary.test/api/turista/contexto-generacion' => Http::response(['data' => [
                'preferencias' => null, 'reglas_composicion' => ['separacion_visitas_min' => 30],
            ]]),
            self::GENERAR => $respuestaGeneracion,
        ]);
    }

    private function generacionesEnviadas(): int
    {
        return Http::recorded(fn (Request $peticion): bool => $peticion->url() === self::GENERAR)->count();
    }
}
