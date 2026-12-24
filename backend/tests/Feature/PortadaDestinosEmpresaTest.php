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

    private function crearEmpresa(string $estado = 'activo'): void
    {
        DB::table('organizaciones')->insert(['id' => 7, 'nombre' => 'Antonella Tours', 'slug' => 'antonella-tours', 'tipo' => 'agencia_viajes', 'estado' => $estado]);
    }

    public function test_titula_los_destinos_con_el_nombre_de_la_empresa_y_marca_su_disponibilidad(): void
    {
        $this->crearEmpresa();
        $this->simularCatalogo([
            ['id' => 12, 'nombre' => 'Tumbes', 'region' => 'Tumbes', 'pais' => 'Perú', 'descripcion' => 'Ruta del norte.', 'estado' => 'inactivo'],
            ['id' => 11, 'nombre' => 'Chimbote', 'region' => 'Áncash', 'pais' => 'Perú', 'descripcion' => 'Bahía y caletas.', 'estado' => 'activo'],
        ]);

        $this->get('/e/antonella-tours')->assertOk()
            ->assertSee(__('home.destinations_title', ['company' => 'Antonella Tours']))
            ->assertSeeInOrder([__('home.destination_available'), 'Chimbote', __('home.destination_closed'), 'Tumbes'])
            ->assertSee(route('catalogo.atractivos.index', ['empresa' => 'antonella-tours', 'destino_id' => 11]), false)
            ->assertDontSee(route('catalogo.atractivos.index', ['empresa' => 'antonella-tours', 'destino_id' => 12]), false);
    }

    public function test_la_portada_propia_del_destino_tiene_prioridad_sobre_la_foto_de_respaldo(): void
    {
        $this->crearEmpresa();
        $portada = 'https://catalogo.test/storage/destinos/portadas/chimbote.png';
        $this->simularCatalogo([
            ['id' => 11, 'nombre' => 'Chimbote', 'pais' => 'Perú', 'estado' => 'activo', 'portada_url' => $portada],
            ['id' => 13, 'nombre' => 'Arequipa', 'pais' => 'Perú', 'estado' => 'activo', 'portada_url' => 'https://catalogo.test/storage/destinos/portadas/arequipa.png'],
            ['id' => 14, 'nombre' => 'Puno', 'pais' => 'Perú', 'estado' => 'activo', 'portada_url' => null],
            ['id' => 15, 'nombre' => 'Casma', 'pais' => 'Perú', 'estado' => 'activo'],
        ]);

        $html = $this->get('/e/antonella-tours')->assertOk()
            ->assertSee(__('home.explore_attractions'))
            ->assertSee(route('catalogo.atractivos.index', ['empresa' => 'antonella-tours']), false)
            ->getContent();

        $this->assertStringContainsString("--tc-destination-image: url(&#039;{$portada}&#039;)", $html);
        // Arequipa tiene foto de respaldo, pero se usa la portada que subió la empresa (sin crédito de terceros).
        $this->assertStringContainsString('url(&#039;https://catalogo.test/storage/destinos/portadas/arequipa.png&#039;)', $html);
        $this->assertStringNotContainsString('--tc-destination-image: url(&#039;'.asset('images/home-hero/arequipa-atardecer.png'), $html);
        // Sin portada propia: foto de respaldo si existe; si no, el degradado de la tarjeta.
        $this->assertStringContainsString('images/destinations/puno.jpg', $html);
        $this->assertSame(3, substr_count($html, '--tc-destination-image:'));
    }

    public function test_muestra_hasta_seis_destinos_con_los_disponibles_primero(): void
    {
        $this->crearEmpresa();
        $destinos = [];
        foreach (['Ayacucho', 'Cajamarca', 'Huaraz', 'Puno', 'Tarapoto', 'Tumbes', 'Huancayo'] as $indice => $nombre) {
            $destinos[] = ['id' => 20 + $indice, 'nombre' => $nombre, 'pais' => 'Perú', 'estado' => 'inactivo'];
        }
        $destinos[] = ['id' => 11, 'nombre' => 'Chimbote', 'pais' => 'Perú', 'estado' => 'activo'];
        $this->simularCatalogo($destinos);

        $html = $this->get('/e/antonella-tours')->assertOk()->getContent();

        $this->assertSame(6, substr_count($html, 'tc-destination-status--'));
        $this->assertSame(1, substr_count($html, 'tc-destination-status--open'));
        $this->assertStringContainsString('Huaraz', $html);
        $this->assertStringNotContainsString('Tarapoto', $html);
    }

    public function test_una_empresa_inexistente_o_inactiva_no_tiene_portal(): void
    {
        $this->crearEmpresa('inactivo');
        Http::fake();

        $this->get('/e/antonella-tours')->assertNotFound();
        $this->get('/e/empresa-desconocida')->assertNotFound();
        Http::assertNothingSent();
    }

    /** @param  list<array<string, mixed>>  $destinos */
    private function simularCatalogo(array $destinos): void
    {
        Http::fake([
            'https://catalogo.test/api/catalogo/destinos?organizacion_id=7&page=1' => ['data' => ['data' => $destinos, 'current_page' => 1, 'last_page' => 1]],
            'https://catalogo.test/api/catalogo/actividades?page=1&organizacion_id=7' => ['data' => ['data' => [], 'current_page' => 1, 'last_page' => 1]],
        ]);
    }
}
