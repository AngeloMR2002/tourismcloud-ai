<?php

namespace Tests\Feature;

use App\Modules\Itinerarios\Services\CuotaSemanalIA;
use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Itinerarios con IA por semana: el mismo límite para todos los turistas, sin planes. */
class CuotaSemanalIATest extends TestCase
{
    use RefreshDatabase;

    private const string GENERAR = 'https://ai.test/api/ia/itinerarios/generar';

    private const array DATOS = ['destino_id' => '4', 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10'];

    private Usuario $turista;

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql' || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Estas pruebas requieren PostgreSQL y una base exclusiva cuyo nombre termine en _test.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        config([
            'services.ai.url' => 'https://ai.test',
            'services.ai.secreto' => self::SECRETO_IA,
            'services.ai.generaciones_por_minuto' => 100,
            'services.ai.generaciones_por_hora' => 100,
            'itinerary.url' => 'https://itinerary.test',
            'itinerary.secreto' => str_repeat('i', 32),
        ]);

        $this->turista = Usuario::create(UserFactory::new()->raw(['rol' => 'turista', 'estado' => 'activo']));
    }

    private function simularIA($respuesta = null): void
    {
        Http::fake([
            'https://itinerary.test/api/turista/contexto-generacion' => Http::response(['data' => [
                'preferencias' => null, 'reglas_composicion' => ['separacion_visitas_min' => 30],
            ]]),
            self::GENERAR => $respuesta ?? Http::response(['solicitud_id' => '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6', 'resultado' => ['dias' => []]], 201),
        ]);
    }

    private function generar()
    {
        return $this->actingAs($this->turista)->post(route('itinerarios.personalizado.generar'), self::DATOS);
    }

    private function generacionesEnviadas(): int
    {
        return Http::recorded(fn (PeticionHttp $peticion): bool => $peticion->url() === self::GENERAR)->count();
    }

    public function test_cada_turista_tiene_cinco_itinerarios_por_semana_sin_llamar_a_la_ia_despues(): void
    {
        $this->simularIA();

        for ($i = 0; $i < CuotaSemanalIA::LIMITE; $i++) {
            $this->generar()->assertSessionHasNoErrors();
        }
        $this->generar()->assertSessionHasErrors('generacion');

        $this->assertSame(5, $this->generacionesEnviadas());
        $this->assertSame(5, DB::table('generaciones_ia')->where('usuario_id', $this->turista->id)->count());
        $this->assertSame(0, app(CuotaSemanalIA::class)->restantes($this->turista));
    }

    public function test_una_generacion_fallida_no_cuenta(): void
    {
        $this->simularIA(Http::response(['error' => 'no disponible'], 503));

        $this->generar()->assertServiceUnavailable();

        $this->assertSame(0, DB::table('generaciones_ia')->count());
    }

    public function test_la_cuota_se_renueva_el_lunes_a_medianoche_de_lima(): void
    {
        $this->simularIA();
        // Domingo 20/12/2026 23:30 en Lima = lunes 21/12 04:30 UTC: aún es la semana anterior en Lima.
        $this->travelTo(Carbon::parse('2026-12-20 23:30', 'America/Lima'));
        for ($i = 0; $i < CuotaSemanalIA::LIMITE; $i++) {
            $this->generar()->assertSessionHasNoErrors();
        }
        $this->generar()->assertSessionHasErrors('generacion');

        $this->travelTo(Carbon::parse('2026-12-21 00:00', 'America/Lima'));
        $this->generar()->assertSessionHasNoErrors();
        $this->assertSame(6, $this->generacionesEnviadas());
    }
}
