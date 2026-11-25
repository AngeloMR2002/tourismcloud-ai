<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PreferenciasAccesoTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $turista;

    private Usuario $otroTurista;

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
        config(['itinerary.url' => 'https://itinerary.test', 'itinerary.secreto' => str_repeat('i', 32)]);
        Http::preventStrayRequests();
        $this->turista = Usuario::create(UserFactory::new()->raw(['rol' => 'turista']));
        $this->otroTurista = Usuario::create(UserFactory::new()->raw(['rol' => 'turista']));
    }

    private function datosPreferencia(array $datos = []): array
    {
        return array_replace([
            'presupuesto_max' => 500,
            'dias_disponibles' => 3,
            'hora_inicio_preferida' => '08:00',
            'hora_fin_preferida' => '20:00',
        ], $datos);
    }

    public function test_un_turista_no_accede_a_las_preferencias_de_otro_por_autoservicio(): void
    {
        $this->actingAs($this->turista);

        $this->get(route('preferencias.turista', $this->otroTurista->id))->assertForbidden();
        $this->get(route('preferencias.turista.edit', ['turistaId' => $this->otroTurista->id, 'preferenciaId' => 20]))->assertForbidden();
        $this->put(route('preferencias.turista.update', ['turistaId' => $this->otroTurista->id, 'preferenciaId' => 20]), $this->datosPreferencia())->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_store_ignora_un_turista_id_manipulado_y_usa_el_usuario_autenticado(): void
    {
        $url = 'https://itinerary.test/api/turista/preferencias/mia';
        Http::fake([$url => Http::response(['data' => []], 201)]);
        $this->actingAs($this->turista);

        $this->post(route('preferencias.store'), $this->datosPreferencia([
            'turista_id' => $this->otroTurista->id,
        ]))->assertSessionHasNoErrors()->assertRedirect(route('preferencias.turista', $this->turista->id));

        Http::assertSent(fn (Request $request): bool => $request->url() === $url
            && $request->method() === 'PUT'
            && ! array_key_exists('turista_id', $request->data())
            && $request['presupuesto_max'] === 500);
    }

    public function test_las_rutas_administrativas_genericas_rechazan_a_un_turista(): void
    {
        $this->actingAs($this->turista);

        $this->get(route('preferencias.index'))->assertForbidden();
        $this->get(route('preferencias.show', 20))->assertForbidden();
        $this->get(route('preferencias.edit', 20))->assertForbidden();
        $this->put(route('preferencias.update', 20), $this->datosPreferencia(['turista_id' => $this->otroTurista->id]))->assertForbidden();
        $this->delete(route('preferencias.destroy', 20))->assertForbidden();
        $this->get(route('preferencias.recientes'))->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_un_administrador_si_gestiona_cualquier_preferencia(): void
    {
        $administrador = Usuario::create(UserFactory::new()->raw(['rol' => 'administrador']));

        $url = 'https://itinerary.test/api/admin/preferencias';
        $preferencia = ['id' => '20', 'turista_id' => (string) $this->otroTurista->id, 'categorias' => []] + $this->datosPreferencia();
        Http::fake([
            $url => ['data' => [$preferencia]],
            $url.'/20' => Http::sequence()->push(['data' => $preferencia])->pushStatus(204),
        ]);

        $this->actingAs($administrador);

        $this->get(route('preferencias.index'))->assertOk();
        $this->get(route('preferencias.show', 20))->assertOk();
        $this->delete(route('preferencias.destroy', 20))->assertRedirect(route('preferencias.index'));
        Http::assertSent(fn (Request $request): bool => $request->url() === $url.'/20' && $request->method() === 'DELETE');
    }
}
