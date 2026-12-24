<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->usarPortalDePrueba();
        config(['catalogo.url' => 'https://catalogo.test']);
        Http::preventStrayRequests();
    }

    public function test_la_pagina_principal_lista_las_empresas_sin_consultar_el_catalogo(): void
    {
        Http::fake();

        $this->get('/')->assertOk()
            ->assertSee('Antonella Tours')
            ->assertSee(route('portal.inicio', ['empresa' => 'antonella-tours']), false);
        Http::assertNothingSent();
    }

    public function test_la_portada_de_la_empresa_responde_con_su_catalogo_remoto(): void
    {
        $pagina = ['data' => ['data' => [], 'current_page' => 1, 'last_page' => 1]];
        Http::fake([
            'https://catalogo.test/api/catalogo/destinos?organizacion_id=1&page=1' => $pagina,
            'https://catalogo.test/api/catalogo/actividades?page=1&organizacion_id=1' => $pagina,
        ]);

        $this->get(self::PORTAL_PRUEBA)->assertOk();
        Http::assertSentCount(2);
    }

    public function test_la_portada_carga_con_un_aviso_si_el_catalogo_no_responde(): void
    {
        Http::fake(['https://catalogo.test/*' => Http::failedConnection()]);

        $this->get(self::PORTAL_PRUEBA)->assertOk()
            ->assertSee(__('home.catalog_unavailable'))
            ->assertDontSee(__('home.destination_available'));
    }
}
