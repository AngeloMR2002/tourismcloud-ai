<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VersionPlataformaTest extends TestCase
{
    public function test_expone_la_version_configurada_de_la_plataforma(): void
    {
        config(['app.version' => '9.8.7']);

        $this->getJson('/api/version')
            ->assertOk()
            ->assertExactJson(['nombre' => 'TourismCloud AI', 'version' => '9.8.7']);
    }

    public function test_muestra_la_version_en_el_pie_de_pagina(): void
    {
        $this->withoutVite();
        $this->usarPortalDePrueba();
        config(['app.version' => '9.8.7', 'catalogo.url' => 'https://catalogo.test']);
        Http::fake(['https://catalogo.test/*' => Http::failedConnection()]);

        $this->get(self::PORTAL_PRUEBA)->assertOk()->assertSee('v9.8.7');
    }
}
