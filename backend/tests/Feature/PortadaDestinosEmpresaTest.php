<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PortadaDestinosEmpresaTest extends TestCase
{
    use RefreshDatabase;

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql' || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Las pruebas requieren una base PostgreSQL exclusiva.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['catalogo.url' => 'https://catalogo.test', 'app.empresa_organizacion_id' => 7]);
        Http::preventStrayRequests();
    }

    public function test_titula_los_destinos_con_el_nombre_de_la_empresa_y_marca_su_disponibilidad(): void
    {
        DB::table('organizaciones')->insert(['id' => 7, 'nombre' => 'Antonella Tours', 'tipo' => 'agencia_viajes', 'estado' => 'activo']);

        $this->simularCatalogo([
            ['id' => 12, 'nombre' => 'Tumbes', 'region' => 'Tumbes', 'pais' => 'Perú', 'descripcion' => 'Ruta del norte.', 'estado' => 'inactivo'],
            ['id' => 11, 'nombre' => 'Chimbote', 'region' => 'Áncash', 'pais' => 'Perú', 'descripcion' => 'Bahía y caletas.', 'estado' => 'activo'],
        ]);

        $this->get('/')->assertOk()
            ->assertSee(__('home.destinations_title', ['company' => 'Antonella Tours']))
            ->assertSeeInOrder([__('home.destination_available'), 'Chimbote', __('home.destination_closed'), 'Tumbes'])
            ->assertSee(route('catalogo.atractivos.index', ['destino_id' => 11]), false)
            ->assertDontSee(route('catalogo.atractivos.index', ['destino_id' => 12]), false);
    }

    public function test_muestra_hasta_seis_destinos_con_los_disponibles_primero(): void
    {
        $destinos = [];
        foreach (['Ayacucho', 'Cajamarca', 'Huaraz', 'Puno', 'Tarapoto', 'Tumbes', 'Huancayo'] as $indice => $nombre) {
            $destinos[] = ['id' => 20 + $indice, 'nombre' => $nombre, 'pais' => 'Perú', 'estado' => 'inactivo'];
        }
        $destinos[] = ['id' => 11, 'nombre' => 'Chimbote', 'pais' => 'Perú', 'estado' => 'activo'];
        $this->simularCatalogo($destinos);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(6, substr_count($html, 'tc-destination-status--'));
        $this->assertSame(1, substr_count($html, 'tc-destination-status--open'));
        $this->assertStringContainsString('Huaraz', $html);
        $this->assertStringNotContainsString('Tarapoto', $html);
    }

    public function test_usa_un_titulo_generico_si_la_organizacion_no_existe(): void
    {
        $this->simularCatalogo([]);

        $this->get('/')->assertOk()
            ->assertSee(__('home.destinations_title_generic').'</h2>', false);
    }

    /** @param  list<array<string, mixed>>  $destinos */
    private function simularCatalogo(array $destinos): void
    {
        Http::fake([
            'https://catalogo.test/api/catalogo/destinos?page=1' => ['data' => ['data' => $destinos, 'current_page' => 1, 'last_page' => 1]],
            'https://catalogo.test/api/catalogo/actividades?page=1' => ['data' => ['data' => [], 'current_page' => 1, 'last_page' => 1]],
        ]);
    }
}
