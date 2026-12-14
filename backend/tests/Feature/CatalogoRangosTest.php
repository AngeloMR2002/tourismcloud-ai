<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CatalogoRangosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->usarPortalDePrueba();
    }

    public function test_inverted_and_negative_ranges_are_rejected_by_all_three_catalogs(): void
    {
        foreach (['actividades', 'atractivos', 'rutas'] as $catalog) {
            $url = route('catalogo.'.$catalog.'.index');
            $this->getJson($url.'?costo_min=100&costo_max=20&duracion_min=180&duracion_max=60')
                ->assertUnprocessable()->assertJsonValidationErrors(['costo_max', 'duracion_max']);
            $this->getJson($url.'?costo_min=-1&duracion_min=-1')
                ->assertUnprocessable()->assertJsonValidationErrors(['costo_min', 'duracion_min']);
        }
    }

    public function test_cards_and_ranges_render_in_english_with_remote_results(): void
    {
        $this->withoutVite();
        config(['catalogo.url' => 'https://catalogo.test']);
        Http::preventStrayRequests();
        $actividad = ['id' => '901', 'nombre' => 'Remote walk', 'descripcion' => null, 'costo' => 0, 'estado' => 'activo'];
        $pagina = ['total' => 1, 'per_page' => 15, 'current_page' => 1, 'last_page' => 1];
        Http::fake([
            'https://catalogo.test/api/catalogo/actividades?costo_max=0&organizacion_id=1' => ['data' => ['data' => [$actividad]] + $pagina],
            'https://catalogo.test/api/catalogo/destinos?page=1&organizacion_id=1' => ['data' => ['data' => [
                ['id' => '91', 'nombre' => 'Cusco', 'estado' => 'activo'],
            ]] + $pagina],
        ]);

        $this->withSession(['interface_locale' => 'en'])
            ->get(route('catalogo.actividades.index', ['costo_max' => 0]))->assertOk()
            ->assertSee('Remote walk')->assertSee('Price (S/)')->assertSee('Duration')->assertSee('No limit')
            ->assertDontSee('favorites.');
    }
}
