<?php

namespace Tests\Feature;

use Tests\TestCase;

class IdentificadorPeticionTest extends TestCase
{
    public function test_conserva_el_identificador_recibido_y_genera_uno_si_falta(): void
    {
        $this->getJson('/api/catalogo/estado', ['X-Request-ID' => 'a1b2c3d4e5f6-backend'])
            ->assertOk()->assertHeader('X-Request-ID', 'a1b2c3d4e5f6-backend');

        $generado = $this->getJson('/api/catalogo/estado')->assertOk()->headers->get('X-Request-ID');
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $generado);
    }
}
