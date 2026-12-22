<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** La versión web funciona como una sola empresa: no quedan el registro de empresas, la plataforma ni los planes. */
class VersionWebSinSaaSTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->usarPortalDePrueba();
        Http::preventStrayRequests();
    }

    /** @return array<string, array{string, string}> */
    public static function rutasRetiradas(): array
    {
        return [
            'registro de empresas' => ['GET', '/registro-empresa'],
            'verificación del registro' => ['GET', '/registro-empresa/verificar/1/abc'],
            'panel de empresas de la plataforma' => ['GET', '/plataforma/empresas'],
            'configuración de IA de la plataforma' => ['GET', '/plataforma/ia/configuracion'],
            'suscripción de la empresa' => ['POST', '/admin/empresa/plan/suscripcion'],
            'plan del turista' => ['GET', '/mi-plan'],
            'suscripción del turista' => ['POST', '/mi-plan/suscripcion'],
            'aviso de Mercado Pago' => ['POST', '/webhooks/mercadopago'],
            'redirección antigua de organizaciones' => ['GET', '/organizaciones'],
        ];
    }

    #[DataProvider('rutasRetiradas')]
    public function test_las_rutas_del_saas_ya_no_existen(string $metodo, string $ruta): void
    {
        $this->call($metodo, $ruta)->assertNotFound();
    }

    public function test_no_quedan_rutas_ni_comandos_del_saas(): void
    {
        foreach (['empresa.registro', 'plataforma.empresas.index', 'plataforma.ia.configuracion.editar', 'turista.plan.mostrar', 'webhooks.mercadopago'] as $nombre) {
            $this->assertFalse(Route::has($nombre), "La ruta {$nombre} no debería existir.");
        }

        $comandos = array_keys(Artisan::all());
        foreach (['plataforma:crear-administrador', 'empresas:limpiar-solicitudes', 'planes:activar-pro'] as $comando) {
            $this->assertNotContains($comando, $comandos);
        }
    }

    public function test_la_raiz_lleva_a_la_portada_de_la_empresa(): void
    {
        $this->get('/')->assertRedirect(self::PORTAL_PRUEBA);
    }

    public function test_el_inicio_de_sesion_no_ofrece_registrar_una_empresa(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('/registro-empresa');
    }
}
