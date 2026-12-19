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

    private Organizacion $andes;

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
        $this->andes = OrganizacionFactory::new()->create(['nombre' => 'Andes', 'slug' => 'andes', 'idioma' => 'en']);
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

    public function test_el_administrador_configura_su_empresa_pero_no_cambia_el_slug_ni_otra_empresa(): void
    {
        $admin = $this->usuario('administrador', $this->antonella);
        $this->antonella->update(['plan' => 'pro', 'plan_vence_el' => now()->addMonth()->toDateString()]);

        $this->actingAs($admin)->put('/admin/empresa', $this->configuracion([
            'nombre' => 'Antonella Tours', 'slug' => 'otro-slug', 'color_primario' => '#1D4ED8',
            'whatsapp' => '+51 (943) 123-456', 'correo_contacto' => 'hola@antonella.test',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->antonella->refresh();
        $this->assertSame(['Antonella Tours', 'antonella', '#1d4ed8', '51943123456'], [
            $this->antonella->nombre, $this->antonella->slug, $this->antonella->color_primario, $this->antonella->whatsapp,
        ]);
        Storage::disk(config('app.empresas_disco'))->assertExists($this->antonella->logo_ruta);
        $this->actingAs($admin)->get("/plataforma/empresas/{$this->andes->id}/editar")->assertForbidden();
        $this->actingAs($admin)->put("/plataforma/empresas/{$this->andes->id}", ['nombre' => 'Mía', 'idioma' => 'es'])->assertForbidden();
    }

    public function test_rechaza_colores_sin_contraste_telefonos_slugs_reservados_y_logos_que_no_son_imagen(): void
    {
        $plataforma = $this->usuario('administrador_plataforma');

        $this->actingAs($plataforma)->put("/plataforma/empresas/{$this->antonella->id}", $this->configuracion([
            'slug' => 'admin', 'color_primario' => '#ffff00', 'whatsapp' => '0123', 'idioma' => 'fr',
            'logo' => UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml'),
        ]))->assertSessionHasErrors(['slug', 'color_primario', 'whatsapp', 'idioma', 'logo']);

        $this->actingAs($plataforma)->put("/plataforma/empresas/{$this->antonella->id}", $this->configuracion(['slug' => 'andes']))
            ->assertSessionHasErrors('slug');
        $this->assertSame('antonella', $this->antonella->refresh()->slug);
    }

    public function test_el_administrador_de_la_plataforma_cambia_el_slug_y_el_portal_anterior_deja_de_existir(): void
    {
        $this->get('/e/antonella')->assertOk();

        $this->actingAs($this->usuario('administrador_plataforma'))
            ->put("/plataforma/empresas/{$this->antonella->id}", $this->configuracion(['slug' => 'antonella-tours']))
            ->assertSessionHasNoErrors();

        $this->get('/e/antonella')->assertNotFound();
        $this->get('/e/antonella-tours')->assertOk()->assertSee('Antonella');
    }

    public function test_el_portal_filtra_el_catalogo_por_su_empresa_y_rechaza_empresas_inactivas(): void
    {
        $this->get('/e/andes/catalogo/actividades')->assertOk();
        Http::assertSent(fn ($peticion): bool => str_starts_with($peticion->url(), 'https://catalogo.test/api/catalogo/actividades')
            && str_contains($peticion->url(), 'organizacion_id='.$this->andes->id));
        Http::assertNotSent(fn ($peticion): bool => str_contains($peticion->url(), 'organizacion_id='.$this->antonella->id));

        $this->actingAs($this->usuario('administrador_plataforma'))
            ->patch("/plataforma/empresas/{$this->andes->id}/estado")->assertRedirect();
        auth()->logout();
        $this->get('/e/andes')->assertNotFound();
        $this->get('/')->assertOk()->assertSee('/e/antonella', false)->assertDontSee('/e/andes', false);
    }

    public function test_el_encabezado_muestra_la_plataforma_hasta_que_se_elige_una_empresa(): void
    {
        $marcaPlataforma = '<span>TourismCloud <b>AI</b></span>';
        $turista = $this->usuario('turista');

        $this->get('/')->assertOk()->assertSee($marcaPlataforma, false)->assertDontSee(__('portal.change_company'));
        $this->actingAs($turista)->get('/favoritos')->assertOk()
            ->assertSee($marcaPlataforma, false)->assertDontSee(__('portal.change_company'));

        $this->actingAs($turista)->get('/e/andes')->assertOk()->assertSee('<span>Andes</span>', false);
        $this->actingAs($turista)->get('/favoritos')->assertOk()
            ->assertSee('<span>Andes</span>', false)->assertSee(__('portal.change_company'));
        // El portal principal lista todas las empresas: conserva la marca de la plataforma aunque ya se eligiera una.
        $this->actingAs($turista)->get('/')->assertOk()->assertSee($marcaPlataforma, false)->assertDontSee(__('portal.change_company'));
    }

    public function test_las_direcciones_antiguas_del_catalogo_redirigen_al_portal_de_la_empresa_inicial(): void
    {
        $this->get('/catalogo/atractivos/12?busqueda=museo')
            ->assertStatus(301)->assertRedirect('/e/antonella/catalogo/atractivos/12?busqueda=museo');
    }

    public function test_el_idioma_elegido_prevalece_sobre_el_de_la_empresa(): void
    {
        $this->get('/e/andes')->assertOk()->assertSee('<html lang="en"', false);
        $this->get('/e/antonella')->assertOk()->assertSee('<html lang="es"', false);
        $this->withSession(['interface_locale' => 'es'])->get('/e/andes')->assertOk()->assertSee('<html lang="es"', false);
    }

    public function test_con_el_plan_gratis_la_empresa_no_edita_sus_datos_ni_personaliza_el_portal(): void
    {
        $admin = $this->usuario('administrador', $this->andes);
        Storage::disk(config('app.empresas_disco'))->put('empresas/2/logo.png', 'contenido');
        $this->andes->update(['color_primario' => '#1d4ed8', 'logo_ruta' => 'empresas/2/logo.png']);

        $this->actingAs($admin)->get('/admin/empresa')->assertOk()
            ->assertSee(__('company_settings.pro_only'))->assertSee('disabled', false)->assertDontSee(__('company_settings.save'));
        $this->put('/admin/empresa', ['nombre' => 'Otro nombre', 'idioma' => 'es'])->assertForbidden();
        $this->assertSame('Andes', $this->andes->fresh()->nombre);

        auth()->logout();
        $this->get('/e/andes')->assertOk()->assertDontSee('#1d4ed8')->assertDontSee('/e/andes/logo');
        $this->get('/e/andes/logo')->assertNotFound();

        // Con Pro vigente se muestran; al vencer, el portal vuelve a la apariencia estándar sin borrar nada.
        $this->andes->update(['plan' => 'pro', 'plan_vence_el' => now()->toDateString()]);
        app(DirectorioEmpresas::class)->olvidar();
        $this->get('/e/andes')->assertSee('#1d4ed8');
        $this->get('/e/andes/logo')->assertOk();
        $this->travel(1)->days();
        $this->get('/e/andes')->assertDontSee('#1d4ed8');
        $this->get('/e/andes/logo')->assertNotFound();
        $this->assertSame('empresas/2/logo.png', $this->andes->fresh()->logo_ruta);
    }

    public function test_el_logo_se_sirve_solo_si_la_empresa_tiene_uno(): void
    {
        $this->antonella->update(['plan' => 'pro', 'plan_vence_el' => now()->addMonth()->toDateString()]);
        $this->get('/e/antonella/logo')->assertNotFound();

        Storage::disk(config('app.empresas_disco'))->put('empresas/1/logo-prueba.png', 'contenido');
        $this->antonella->update(['logo_ruta' => 'empresas/1/logo-prueba.png']);
        $this->actingAs($this->usuario('administrador_plataforma'))
            ->put("/plataforma/empresas/{$this->antonella->id}", $this->configuracion(['slug' => 'antonella']))
            ->assertSessionHasNoErrors();

        $this->get('/e/antonella/logo')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
