<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use App\Services\DirectorioEmpresas;
use Database\Factories\OrganizacionFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PortalEmpresaTest extends TestCase
{
    use RefreshDatabase;

    private Organizacion $antonella;

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql' || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Estas pruebas requieren PostgreSQL y una base exclusiva cuyo nombre termine en _test.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake(config('app.empresas_disco'));
        config(['catalogo.url' => 'https://catalogo.test']);
        Http::preventStrayRequests();
        Http::fake(['https://catalogo.test/*' => ['data' => ['data' => [], 'current_page' => 1, 'last_page' => 1]]]);

        $this->antonella = OrganizacionFactory::new()->create(['nombre' => 'Antonella', 'slug' => 'antonella']);
        config(['app.empresa_organizacion_id' => $this->antonella->id]);
    }

    private function usuario(string $rol, ?Organizacion $empresa = null): Usuario
    {
        return Usuario::create(UserFactory::new()->raw(['rol' => $rol, 'organizacion_id' => $empresa?->id]));
    }

    /** @return array<string, mixed> */
    private function configuracion(array $datos = []): array
    {
        return array_replace(['nombre' => 'Antonella', 'idioma' => 'es'], $datos);
    }

    public function test_el_administrador_configura_su_empresa_sin_cambiar_el_slug(): void
    {
        $admin = $this->usuario('administrador', $this->antonella);

        $this->actingAs($admin)->get('/admin/empresa')->assertOk()->assertSee(__('company_settings.save'));
        $this->put('/admin/empresa', $this->configuracion([
            'nombre' => 'Antonella Tours', 'slug' => 'otro-slug', 'color_primario' => '#1D4ED8',
            'whatsapp' => '+51 (943) 123-456', 'correo_contacto' => 'hola@antonella.test',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->antonella->refresh();
        $this->assertSame(['Antonella Tours', 'antonella', '#1d4ed8', '51943123456'], [
            $this->antonella->nombre, $this->antonella->slug, $this->antonella->color_primario, $this->antonella->whatsapp,
        ]);
        Storage::disk(config('app.empresas_disco'))->assertExists($this->antonella->logo_ruta);
    }

    public function test_solo_el_administrador_configura_la_empresa(): void
    {
        foreach (['operador_turistico', 'proveedor'] as $rol) {
            $this->actingAs($this->usuario($rol, $this->antonella))->put('/admin/empresa', $this->configuracion(['nombre' => 'Otra']))
                ->assertForbidden();
        }
        $this->actingAs($this->usuario('turista'))->get('/admin/empresa')->assertForbidden();
        $this->assertSame('Antonella', $this->antonella->fresh()->nombre);
    }

    public function test_rechaza_colores_sin_contraste_telefonos_idiomas_y_logos_que_no_son_imagen(): void
    {
        $this->actingAs($this->usuario('administrador', $this->antonella))->put('/admin/empresa', $this->configuracion([
            'color_primario' => '#ffff00', 'whatsapp' => '0123', 'idioma' => 'fr',
            'logo' => UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml'),
        ]))->assertSessionHasErrors(['color_primario', 'whatsapp', 'idioma', 'logo']);
    }

    public function test_la_raiz_lleva_a_la_portada_de_la_empresa_y_el_portal_filtra_su_catalogo(): void
    {
        $this->get('/')->assertRedirect('/e/antonella');
        $this->get('/e/antonella')->assertOk()->assertSee('<span>Antonella</span>', false);

        $this->get('/e/antonella/catalogo/actividades')->assertOk();
        Http::assertSent(fn ($peticion): bool => str_starts_with($peticion->url(), 'https://catalogo.test/api/catalogo/actividades')
            && str_contains($peticion->url(), 'organizacion_id='.$this->antonella->id));

        $this->get('/e/otra-empresa')->assertNotFound();
    }

    public function test_el_encabezado_lleva_siempre_la_marca_de_la_empresa(): void
    {
        $turista = $this->usuario('turista');

        $this->actingAs($turista)->get('/favoritos')->assertOk()
            ->assertSee('<span>Antonella</span>', false)->assertDontSee(__('portal.change_company'));
    }

    public function test_las_direcciones_antiguas_del_catalogo_redirigen_al_portal_de_la_empresa(): void
    {
        $this->get('/catalogo/atractivos/12?busqueda=museo')
            ->assertStatus(301)->assertRedirect('/e/antonella/catalogo/atractivos/12?busqueda=museo');
    }

    public function test_el_idioma_elegido_prevalece_sobre_el_de_la_empresa(): void
    {
        $this->antonella->update(['idioma' => 'en']);
        app(DirectorioEmpresas::class)->olvidar();

        $this->get('/e/antonella')->assertOk()->assertSee('<html lang="en"', false);
        $this->withSession(['interface_locale' => 'es'])->get('/e/antonella')->assertOk()->assertSee('<html lang="es"', false);
    }

    public function test_el_portal_muestra_el_color_y_el_logo_sin_depender_de_un_plan(): void
    {
        $this->get('/e/antonella/logo')->assertNotFound();

        Storage::disk(config('app.empresas_disco'))->put('empresas/1/logo-prueba.png', 'contenido');
        $this->antonella->update(['color_primario' => '#1d4ed8', 'logo_ruta' => 'empresas/1/logo-prueba.png']);
        app(DirectorioEmpresas::class)->olvidar();

        $this->get('/e/antonella')->assertOk()->assertSee('#1d4ed8')->assertSee('/e/antonella/logo');
        $this->get('/e/antonella/logo')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
