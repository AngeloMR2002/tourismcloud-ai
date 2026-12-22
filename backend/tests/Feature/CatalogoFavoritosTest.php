<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CatalogoFavoritosTest extends TestCase
{
    use RefreshDatabase;

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql' || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Se requiere una base PostgreSQL exclusiva _test.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'catalogo.url' => 'https://catalogo.test',
            'catalogo.identidad.secreto' => str_repeat('c', 32),
        ]);
        Http::preventStrayRequests();
    }

    private function usuario(array $attributes = []): Usuario
    {
        return Usuario::create(UserFactory::new()->raw($attributes));
    }

    public function test_guest_is_sent_to_login_without_saving_and_returns_after_registration(): void
    {
        $item = ['id' => '901', 'nombre' => 'Paseo remoto', 'costo' => '20.00', 'estado' => 'activo'];
        Http::fake([$this->consultaVisible('actividad', $item['id']) => $this->pagina([$item])]);
        $url = route('favoritos.confirmar', ['actividad', $item['id']]);

        $this->get($url)->assertRedirect(route('login'))->assertSessionHas('url.intended', $url);
        $this->post(route('favoritos.store', ['actividad', $item['id']]))->assertRedirect(route('login'));
        $this->assertDatabaseCount('favoritos', 0);

        $this->post(route('register.post'), [
            'nombre' => 'Visitante', 'apellido' => 'Prueba', 'email' => 'visitante@example.test',
            'password' => 'Example-12345', 'password_confirmation' => 'Example-12345',
        ])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee(__('favorites.confirm_intro'));
        $this->assertDatabaseCount('favoritos', 0);
    }

    public function test_favorite_is_idempotent_private_and_can_be_removed(): void
    {
        $owner = $this->usuario();
        $other = $this->usuario();
        $item = ['id' => '901', 'nombre' => 'Solo mi favorito', 'costo' => '20.00', 'estado' => 'activo'];
        Http::fake([$this->consultaVisible('actividad', $item['id']) => $this->pagina([$item])]);
        $url = route('favoritos.store', ['actividad', $item['id']]);

        $this->actingAs($owner)->postJson($url, ['usuario_id' => $other->id])->assertOk()->assertJson(['saved' => true]);
        $this->postJson($url)->assertOk();
        $this->assertDatabaseCount('favoritos', 1);
        $this->assertDatabaseHas('favoritos', ['usuario_id' => $owner->id, 'tipo' => 'actividad', 'recurso_id' => $item['id']]);
        $this->get(route('favoritos.index'))->assertOk()->assertSee('Solo mi favorito')->assertSee('aria-pressed="true"', false);

        $this->actingAs($other)->get(route('favoritos.index'))->assertOk()->assertDontSee('Solo mi favorito');
        $this->deleteJson($url)->assertOk();
        $this->assertDatabaseCount('favoritos', 1);
        $this->actingAs($owner)->deleteJson($url)->assertOk()->assertJson(['saved' => false]);
        $this->assertDatabaseCount('favoritos', 0);
    }

    public function test_hidden_deleted_and_unknown_resources_cannot_be_saved(): void
    {
        $oculto = '901';
        $eliminado = '902';
        Http::fake([
            $this->consultaVisible('actividad', $oculto) => $this->pagina([]),
            $this->consultaVisible('actividad', $eliminado) => $this->pagina([]),
        ]);
        $this->actingAs($this->usuario());

        $this->postJson(route('favoritos.store', ['actividad', $oculto]))->assertNotFound();
        $this->postJson(route('favoritos.store', ['actividad', $eliminado]))->assertNotFound();
        $this->postJson(route('favoritos.store', ['usuarios', $oculto]))->assertNotFound();
        Http::assertSentCount(2);

        $this->assertDatabaseCount('favoritos', 0);
    }

    public function test_inactive_account_cannot_save(): void
    {

        $this->actingAs($this->usuario(['estado' => 'inactivo']))
            ->postJson(route('favoritos.store', ['actividad', '901']))->assertForbidden()
            ->assertJsonPath('message', __('favorites.account_inactive'));
        $this->assertDatabaseCount('favoritos', 0);
    }

    public function test_all_supported_types_are_saved_and_hidden_items_disappear(): void
    {
        $items = [
            'atractivo' => ['id' => '901', 'nombre' => 'Mirador único', 'costo_entrada' => '10.00'],
            'actividad' => ['id' => '902', 'nombre' => 'Paseo único', 'costo' => '20.00'],
            'establecimiento' => ['id' => '903', 'nombre' => 'Hotel único', 'tipo' => 'hotel'],
            'ruta' => ['id' => '904', 'nombre' => 'Ruta única', 'paradas_count' => 2],
        ];
        $visibles = true;
        $respuestas = [];
        foreach ($items as $tipo => $item) {
            $respuestas[$this->consultaVisible($tipo, $item['id'])] = function () use (&$visibles, $tipo, $item) {
                $filas = ! $visibles && in_array($tipo, ['atractivo', 'ruta'], true) ? [] : [$item];

                return Http::response($this->pagina($filas));
            };
        }
        Http::fake($respuestas);
        $this->actingAs($this->usuario());

        foreach ($items as $tipo => $item) {
            $this->postJson(route('favoritos.store', [$tipo, $item['id']]))->assertOk();
            $this->get(route('favoritos.index', ['tipo' => $tipo]))->assertOk()->assertSee($item['nombre']);
        }
        $visibles = false;
        $this->get(route('favoritos.index'))->assertOk()->assertDontSee('Mirador único')->assertDontSee('Ruta única')->assertSee('Hotel único');
        $this->postJson(route('favoritos.store', ['ruta', '904']))->assertNotFound();
    }

    public function test_cards_show_remote_reviews_only_on_supported_resources_and_escape_text(): void
    {
        $this->usarPortalDePrueba();
        $destino = ['id' => '91', 'nombre' => 'Cusco', 'estado' => 'activo'];
        $atractivo = [
            'id' => '901', 'destino_id' => '91', 'nombre' => '<script>bad()</script>',
            'costo_entrada' => '25.00', 'estado' => 'activo', 'destino' => $destino,
        ];
        $actividad = [
            'id' => '902', 'destino_id' => '91', 'nombre' => 'Paseo remoto',
            'costo' => '20.00', 'estado' => 'activo', 'destino' => $destino, 'descripcion' => null,
        ];
        Http::fake([
            'https://catalogo.test/api/catalogo/atractivos?organizacion_id=1' => $this->pagina([$atractivo]),
            'https://catalogo.test/api/catalogo/atractivos/opciones?organizacion_id=1' => ['data' => ['destinos' => [$destino], 'categorias' => []]],
            'https://catalogo.test/api/catalogo/valoraciones/resumenes?tipo=atractivo&ids%5B0%5D=901&organizacion_id=1' => ['data' => [[
                'valorable_type' => 'atractivo', 'valorable_id' => '901', 'total_resenas' => 2, 'promedio_puntuacion' => 4,
                'distribucion_estrellas' => [
                    5 => ['estrella' => 5, 'cantidad' => 1, 'porcentaje' => 50],
                    4 => ['estrella' => 4, 'cantidad' => 0, 'porcentaje' => 0],
                    3 => ['estrella' => 3, 'cantidad' => 1, 'porcentaje' => 50],
                    2 => ['estrella' => 2, 'cantidad' => 0, 'porcentaje' => 0],
                    1 => ['estrella' => 1, 'cantidad' => 0, 'porcentaje' => 0],
                ],
            ]]],
            'https://catalogo.test/api/catalogo/actividades?organizacion_id=1' => $this->pagina([$actividad]),
            'https://catalogo.test/api/catalogo/actividades?page=1&organizacion_id=1' => $this->pagina([$actividad]),
            'https://catalogo.test/api/catalogo/destinos?activos=1&organizacion_id=1&page=1' => $this->pagina([$destino]),
            'https://catalogo.test/api/catalogo/destinos?organizacion_id=1&page=1' => $this->pagina([$destino]),
            'https://catalogo.test/api/catalogo/destinos?page=1&organizacion_id=1' => $this->pagina([$destino]),
        ]);

        $this->get(route('catalogo.atractivos.index'))->assertOk()
            ->assertSee('4.0')->assertSee('(2)')->assertSee('S/ 25.00')
            ->assertSee('&lt;script&gt;bad()&lt;/script&gt;', false)->assertDontSee('<script>bad()</script>', false)
            ->assertDontSee('tc-card-cta', false);
        $this->get(route('catalogo.actividades.index'))->assertOk()->assertSee('Paseo remoto')->assertDontSee('tc-discovery-card__rating', false);
        $this->get(route('portal.inicio'))->assertOk()->assertSee('tc-discovery-card', false);
    }

    private function consultaVisible(string $tipo, string $id): string
    {
        return "https://catalogo.test/api/consulta-catalogo/{$tipo}?ids%5B0%5D={$id}&visibles=1&page=1";
    }

    private function pagina(array $items): array
    {
        return ['data' => ['data' => $items, 'total' => count($items), 'per_page' => 100, 'current_page' => 1, 'last_page' => 1]];
    }
}
