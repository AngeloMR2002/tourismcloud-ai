<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class ItinerariosRemotosTest extends TestCase
{
    use RefreshDatabase;

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql'
            || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Las pruebas requieren una base PostgreSQL exclusiva.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'itinerary.url' => 'https://itinerary.test',
            'itinerary.secreto' => bin2hex(random_bytes(32)),
            'catalogo.url' => 'https://catalogo.test',
            'catalogo.identidad.secreto' => bin2hex(random_bytes(32)),
        ]);
        Http::preventStrayRequests();
    }

    public function test_el_turista_lista_crea_y_edita_visitas_remotas_con_identidad_firmada(): void
    {
        $usuario = $this->usuario();
        $itinerario = $this->itinerario();
        $ruta = '/api/turista/itinerarios';
        Http::fake([
            'https://itinerary.test'.$ruta.'/70/items/90' => Http::sequence()->push(['data' => []])->pushStatus(204),
            'https://itinerary.test'.$ruta.'/70/items' => Http::response(['data' => []], 201),
            'https://itinerary.test'.$ruta.'/70' => Http::sequence()->push(['data' => $itinerario])->pushStatus(204),
            'https://itinerary.test'.$ruta.'?*' => Http::response($this->pagina([$itinerario])),
            'https://itinerary.test'.$ruta => Http::response(['data' => $itinerario], 201),
            'https://catalogo.test/*' => fn (Request $request) => $this->catalogo($request),
        ]);

        $this->actingAs($usuario)->post(route('itinerarios.store'), [
            'destino_id' => 7, 'nombre' => 'Viaje remoto', 'dias' => 1, 'componer_automaticamente' => '0',
        ])->assertSessionHasNoErrors()->assertRedirect(route('itinerarios.index'));
        $this->get(route('itinerarios.index', ['buscar' => 'Viaje remoto', 'page' => 1]))->assertOk()->assertSee('Viaje remoto');
        $this->get(route('itinerarios.show', 70))->assertOk()->assertSee('Destino API')->assertSee('itinerarios/70/items/90', false);

        $datos = ['itinerario_dia_id' => 80, 'hora_inicio' => '10:00', 'hora_fin' => '11:00'];
        $this->post(route('itinerarios.items.store', 70), $datos + ['entidad' => 'atractivo:8'])
            ->assertRedirect(route('itinerarios.show', 70));
        $this->put(route('itinerarios.items.update', [70, 90]), $datos)->assertRedirect(route('itinerarios.show', 70));
        $this->delete(route('itinerarios.items.destroy', [70, 90]))->assertRedirect(route('itinerarios.show', 70));
        $this->delete(route('itinerarios.destroy', 70))->assertRedirect(route('itinerarios.index'));

        Http::assertSent(function (Request $request) use ($usuario, $ruta): bool {
            if ($request->method() !== 'POST' || $request->url() !== 'https://itinerary.test'.$ruta) {
                return false;
            }

            $claims = JWT::decode(substr($request->header('Authorization')[0], 7), new Key(config('itinerary.secreto'), 'HS256'));

            return $claims->sub === (string) $usuario->id && $claims->aud === 'tourismcloud-itinerary'
                && $claims->target === $ruta && $claims->body_sha256 === hash('sha256', $request->body())
                && $request['componer_automaticamente'] === false;
        });
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/70/items')
            && $request['entidad_tipo'] === 'atractivo' && $request['entidad_id'] === '8');
        self::assertFalse(Schema::hasTable('itinerarios'));
    }

    public function test_agenda_dashboard_y_selector_usan_las_consultas_remotas(): void
    {
        $itinerario = $this->itinerario();
        $resumen = ['data' => ['total_itinerarios' => 1, 'itinerarios_recientes' => [$itinerario]]];
        $host = 'https://itinerary.test';
        Http::fake([
            $host.'/api/turista/itinerarios/agenda' => Http::response($this->pagina([$itinerario]) + [
                'total_programados' => 1, 'presupuesto_referencial' => '40.00', 'resumen_estados' => ['generado' => 1],
            ]),
            $host.'/api/turista/itinerarios/resumen' => Http::response($resumen),
            $host.'/api/admin/itinerarios/resumen' => Http::response($resumen),
            $host.'/api/empresa/itinerarios/calendario*' => Http::response(['data' => [], 'meta' => ['limite_alcanzado' => false]]),
            $host.'/api/turista/itinerarios/opciones?destino_id=7' => Http::response(['data' => [$itinerario]]),
            'https://catalogo.test/*' => fn (Request $request) => $this->catalogo($request),
        ]);

        $this->actingAs($this->usuario())->get('/agenda')->assertOk()->assertSee('Viaje remoto');
        $this->get(route('dashboard'))->assertOk()->assertSee('Viaje remoto');
        $html = Blade::render('<x-agregar-itinerario tipo="atractivo" :$item />', [
            'item' => (object) ['id' => 8, 'destino_id' => 7], 'errors' => new ViewErrorBag,
        ]);
        self::assertStringContainsString('Viaje remoto', $html);
        self::assertStringContainsString('itinerarios/70/items', $html);
        $this->actingAs($this->usuario('administrador'))->get(route('dashboard'))->assertOk()->assertSee('Viaje remoto');
        Http::assertSent(fn (Request $request): bool => $request->url() === $host.'/api/admin/itinerarios/resumen');
    }

    public function test_el_error_de_una_visita_remota_regresa_al_formulario(): void
    {
        Http::fake(['https://itinerary.test/*' => Http::response(['errors' => ['hora_inicio' => ['Horario ocupado.']]], 422)]);
        $this->actingAs($this->usuario())->from(route('itinerarios.show', 70))
            ->post(route('itinerarios.items.store', 70), ['itinerario_dia_id' => 80])
            ->assertRedirect(route('itinerarios.show', 70))->assertSessionHasErrors('hora_inicio');
    }

    private function usuario(string $rol = 'turista'): Usuario
    {
        return Usuario::create(UserFactory::new()->raw(['rol' => $rol, 'estado' => 'activo']));
    }

    private function itinerario(): array
    {
        return [
            'id' => '70', 'destino_id' => '7', 'nombre' => 'Viaje remoto', 'dias' => 1, 'estado' => 'generado',
            'presupuesto_total' => '40.00', 'costo_total_estimado' => '12.50', 'created_at' => '2026-11-21T10:00:00Z',
            'dias_itinerario' => [['id' => '80', 'numero_dia' => 1, 'fecha' => '2026-11-23', 'items' => [[
                'id' => '90', 'entidad_tipo' => 'atractivo', 'entidad_id' => '8', 'hora_inicio' => '10:00',
                'hora_fin' => '11:00', 'costo_estimado' => '12.50',
            ]]]],
        ];
    }

    private function pagina(array $filas): array
    {
        return ['data' => $filas, 'meta' => ['total' => count($filas), 'per_page' => 9, 'current_page' => 1]];
    }

    private function catalogo(Request $request): array
    {
        $destino = str_contains($request->url(), 'destino?') || str_contains($request->url(), 'destinos?');
        $filas = $destino ? [['id' => '7', 'nombre' => 'Destino API', 'estado' => 'activo']] : [];

        return ['data' => ['data' => $filas, 'current_page' => 1, 'last_page' => 1]];
    }
}
