<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_la_pagina_de_inicio_responde_con_el_catalogo_remoto(): void
    {
        $this->withoutVite();
        config(['catalogo.url' => 'https://catalogo.test']);
        Http::preventStrayRequests();
        $pagina = ['data' => ['data' => [], 'current_page' => 1, 'last_page' => 1]];
        Http::fake([
            'https://catalogo.test/api/catalogo/destinos?activos=1&page=1' => $pagina,
            'https://catalogo.test/api/catalogo/actividades?page=1' => $pagina,
        ]);

        $this->get('/')->assertOk();
        Http::assertSentCount(2);
    }
}
