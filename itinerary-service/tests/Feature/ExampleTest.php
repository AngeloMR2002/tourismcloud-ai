<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_la_raiz_identifica_el_servicio_sin_pantallas(): void
    {
        $this->get('/')->assertOk()->assertExactJson(['servicio' => 'itinerary-service', 'version' => config('app.version')]);
    }
}
