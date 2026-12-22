<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PoliticaPrivacidadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->usarPortalDePrueba();
        config(['catalogo.url' => 'https://catalogo.test']);
        Http::fake(['https://catalogo.test/*' => Http::failedConnection()]);
    }

    public function test_la_politica_es_publica_y_muestra_el_correo_de_contacto(): void
    {
        config(['mail.from.address' => 'contacto@tourismai.test']);

        $this->get('/privacidad')
            ->assertOk()
            ->assertSee('<html lang="es"', false)
            ->assertSee('Política de privacidad')
            ->assertSee('El responsable del tratamiento de tus datos es TourismCloud AI.')
            ->assertSee('mailto:contacto@tourismai.test', false)
            ->assertSee('https://developers.google.com/terms/api-services-user-data-policy', false)
            ->assertSee('Servidor privado virtual (VPS)')->assertDontSee('Mercado Pago')
            ->assertDontSee('Proyecto académico');
    }

    public function test_la_politica_se_muestra_en_ingles(): void
    {
        $this->withCookie('tc_locale', 'en')
            ->get('/privacidad')
            ->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('Privacy policy')
            ->assertSee('Limited Use requirements')
            ->assertSee('Virtual private server (VPS)')->assertDontSee('Mercado Pago');
    }

    public function test_sin_remitente_configurado_no_muestra_un_correo_de_ejemplo(): void
    {
        config(['mail.from.address' => 'hello@example.com']);

        $this->get('/privacidad')
            ->assertOk()
            ->assertDontSee('hello@example.com')
            ->assertDontSee('mailto:', false);
    }

    public function test_la_portada_y_el_inicio_de_sesion_enlazan_a_la_politica(): void
    {
        $enlace = 'href="'.route('privacidad').'"';

        $this->get(self::PORTAL_PRUEBA)->assertOk()->assertSee($enlace, false)->assertDontSee('Proyecto académico');
        $this->get('/login')->assertOk()->assertSee($enlace, false);
    }
}
