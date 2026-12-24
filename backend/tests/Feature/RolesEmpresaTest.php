<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\OrganizacionFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RolesEmpresaTest extends TestCase
{
    use RefreshDatabase;

    private Organizacion $antonella;

    private Organizacion $andes;

    private Usuario $plataforma;

    private Usuario $adminAntonella;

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
        Http::preventStrayRequests();

        $this->antonella = OrganizacionFactory::new()->create(['nombre' => 'Antonella']);
        $this->andes = OrganizacionFactory::new()->create(['nombre' => 'Andes']);
        $this->plataforma = $this->usuario('administrador_plataforma');
        $this->adminAntonella = $this->usuario('administrador', $this->antonella);
    }

    private function usuario(string $rol, ?Organizacion $empresa = null, array $atributos = []): Usuario
    {
        return Usuario::create(UserFactory::new()->raw(['rol' => $rol, 'organizacion_id' => $empresa?->id, ...$atributos]));
    }

    /** @return array<string, string> */
    private function datosUsuario(array $datos = []): array
    {
        return array_replace([
            'nombre' => 'Nueva', 'apellido' => 'Cuenta', 'email' => 'nueva@tourismcloud.test',
            'password' => 'password123', 'rol' => 'operador_turistico', 'estado' => 'activo',
        ], $datos);
    }

    public function test_la_base_exige_empresa_al_personal_y_la_prohibe_al_turista_y_a_la_plataforma(): void
    {
        foreach ([['administrador', null], ['proveedor', null], ['turista', $this->antonella->id], ['administrador_plataforma', $this->antonella->id]] as [$rol, $empresa]) {
            try {
                // Punto de guardado: el error no debe abortar la transacción de la prueba.
                DB::transaction(fn () => Usuario::query()->insert([
                    'nombre' => 'X', 'apellido' => 'Y', 'email' => "{$rol}@x.test", 'rol' => $rol, 'estado' => 'activo', 'organizacion_id' => $empresa,
                ]));
                $this->fail("La base aceptó el rol {$rol} con una empresa inválida.");
            } catch (QueryException $excepcion) {
                $this->assertSame('23514', $excepcion->getCode());
            }
        }
    }

    public function test_la_cabecera_muestra_el_rol_traducido_para_cada_perfil(): void
    {
        foreach (['es', 'en'] as $idioma) {
            foreach (Usuario::ROLES as $rol) {
                $this->assertNotSame('ui.role_'.$rol, __('ui.role_'.$rol, [], $idioma), "Falta la etiqueta de $rol en $idioma.");
            }
        }

        $this->actingAs($this->plataforma)->get(route('admin.usuarios.index'))
            ->assertOk()->assertSee('Admin. de plataforma')->assertDontSee('ui.role_');
    }

    public function test_el_administrador_de_empresa_solo_ve_y_gestiona_a_su_personal(): void
    {
        $operadorPropio = $this->usuario('operador_turistico', $this->antonella);
        $operadorAjeno = $this->usuario('operador_turistico', $this->andes);
        $turista = $this->usuario('turista');

        $this->actingAs($this->adminAntonella)->get(route('admin.usuarios.index'))
            ->assertOk()->assertSee($operadorPropio->email)->assertDontSee($operadorAjeno->email)->assertDontSee($turista->email);

        $this->get(route('admin.usuarios.show', $operadorAjeno))->assertNotFound();
        $this->get(route('admin.usuarios.edit', $turista))->assertNotFound();
        $this->patch(route('admin.usuarios.toggle-estado', $operadorAjeno))->assertNotFound();
        $this->delete(route('admin.usuarios.destroy', $operadorAjeno))->assertNotFound();
        $this->assertSame('activo', $operadorAjeno->fresh()->estado);
    }

    public function test_el_administrador_de_empresa_crea_personal_solo_en_su_empresa(): void
    {
        $this->actingAs($this->adminAntonella)
            ->post(route('admin.usuarios.store'), $this->datosUsuario(['organizacion_id' => $this->andes->id]))
            ->assertRedirect(route('admin.usuarios.index'));

        $this->assertSame($this->antonella->id, Usuario::query()->where('email', 'nueva@tourismcloud.test')->value('organizacion_id'));

        foreach (['administrador_plataforma', 'turista'] as $rol) {
            $this->post(route('admin.usuarios.store'), $this->datosUsuario(['email' => "{$rol}@tourismcloud.test", 'rol' => $rol]))
                ->assertSessionHasErrors('rol');
        }
    }

    public function test_el_administrador_de_plataforma_asigna_la_empresa_segun_el_rol(): void
    {
        $this->actingAs($this->plataforma)
            ->post(route('admin.usuarios.store'), $this->datosUsuario())
            ->assertSessionHasErrors(['organizacion_id' => __('admin_users.company_required')]);

        $this->post(route('admin.usuarios.store'), $this->datosUsuario(['rol' => 'turista', 'organizacion_id' => $this->andes->id]))
            ->assertSessionHasErrors(['organizacion_id' => __('admin_users.company_not_allowed')]);

        $this->post(route('admin.usuarios.store'), $this->datosUsuario(['organizacion_id' => $this->andes->id]))
            ->assertRedirect(route('admin.usuarios.index'));

        $this->assertSame($this->andes->id, Usuario::query()->where('email', 'nueva@tourismcloud.test')->value('organizacion_id'));
    }

    public function test_no_se_puede_dejar_a_una_empresa_ni_a_la_plataforma_sin_administrador_activo(): void
    {
        $this->actingAs($this->plataforma)
            ->patch(route('admin.usuarios.toggle-estado', $this->adminAntonella))
            ->assertSessionHas('error', __('admin_users.last_admin_error'));
        $this->put(route('admin.usuarios.update', $this->adminAntonella), $this->datosUsuario([
            'email' => $this->adminAntonella->email, 'rol' => 'proveedor', 'organizacion_id' => $this->antonella->id,
        ]))->assertSessionHas('error', __('admin_users.last_admin_error'));
        $this->delete(route('admin.usuarios.destroy', $this->adminAntonella))
            ->assertSessionHas('error', __('admin_users.last_admin_error'));
        $this->assertSame(['administrador', 'activo'], [$this->adminAntonella->fresh()->rol, $this->adminAntonella->fresh()->estado]);

        $otraPlataforma = $this->usuario('administrador_plataforma');
        $this->actingAs($otraPlataforma)->patch(route('admin.usuarios.toggle-estado', $this->plataforma))
            ->assertSessionHas('exito');
        $this->patch(route('admin.usuarios.toggle-estado', $this->plataforma))->assertSessionHas('exito');

        $this->usuario('administrador', $this->antonella);
        $this->patch(route('admin.usuarios.toggle-estado', $this->adminAntonella))->assertSessionHas('exito');
        $this->assertSame('inactivo', $this->adminAntonella->fresh()->estado);
    }

    public function test_un_administrador_no_puede_cambiarse_de_rol_ni_de_empresa(): void
    {
        $this->usuario('administrador', $this->antonella);

        $this->actingAs($this->adminAntonella)->put(route('admin.usuarios.update', $this->adminAntonella), $this->datosUsuario([
            'email' => $this->adminAntonella->email, 'rol' => 'operador_turistico',
        ]))->assertSessionHas('error', __('admin_users.self_role_error'));

        $this->assertSame('administrador', $this->adminAntonella->fresh()->rol);
    }

    public function test_solo_la_plataforma_registra_empresas_con_su_primer_administrador(): void
    {
        $datos = [
            'nombre' => 'Huaraz Travel', 'ruc' => '20600000013', 'tipo' => 'agencia_viajes',
            'administrador' => ['nombre' => 'Ana', 'apellido' => 'Q.', 'email' => 'ana@huaraz.test', 'password' => 'password123'],
        ];

        $this->actingAs($this->adminAntonella)->get(route('plataforma.empresas.index'))->assertForbidden();
        $this->post(route('plataforma.empresas.store'), $datos)->assertForbidden();

        $this->actingAs($this->plataforma)->post(route('plataforma.empresas.store'), $datos)
            ->assertRedirect(route('plataforma.empresas.index'));

        $empresa = Organizacion::query()->where('nombre', 'Huaraz Travel')->firstOrFail();
        $administrador = Usuario::query()->where('email', 'ana@huaraz.test')->firstOrFail();
        $this->assertSame(['administrador', $empresa->id], [$administrador->rol, $administrador->organizacion_id]);
        $this->get(route('plataforma.empresas.index'))->assertOk()->assertSee('Huaraz Travel');
    }

    public function test_el_personal_de_una_empresa_desactivada_pierde_el_acceso(): void
    {
        $this->actingAs($this->plataforma)->patch(route('plataforma.empresas.toggle-estado', $this->antonella))
            ->assertSessionHas('exito', __('platform_companies.deactivated'));
        $this->post(route('logout'));

        $this->post(route('login.post'), ['email' => $this->adminAntonella->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('auth.company_inactive')]);
        $this->assertGuest();

        $this->actingAs($this->adminAntonella)->get(route('admin.usuarios.index'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_la_configuracion_de_ia_y_los_cambios_de_destinos_no_son_de_la_otra_cuenta(): void
    {
        $this->actingAs($this->adminAntonella)->get(route('plataforma.ia.configuracion.editar'))->assertForbidden();
        $this->actingAs($this->plataforma)->get(route('admin.destinos.create'))->assertForbidden();
        $this->post(route('admin.destinos.store'), [])->assertForbidden();
    }

    public function test_el_destino_solo_se_asigna_a_un_operador_de_la_misma_empresa(): void
    {
        $operadorAjeno = $this->usuario('operador_turistico', $this->andes);

        $this->actingAs($this->adminAntonella)->post(route('admin.destinos.store'), [
            'nombre' => 'Caraz', 'pais' => 'Perú', 'estado' => 'activo', 'operador_id' => $operadorAjeno->id,
        ])->assertSessionHasErrors('operador_id');
    }

    public function test_el_comando_crea_al_administrador_de_la_plataforma_sin_empresa(): void
    {
        $this->artisan('plataforma:crear-administrador', ['email' => 'Root@TourismCloud.test', '--no-interaction' => true])
            ->assertSuccessful();
        $this->artisan('plataforma:crear-administrador', ['email' => 'root@tourismcloud.test', '--no-interaction' => true])
            ->assertFailed();

        $administrador = Usuario::query()->where('email', 'root@tourismcloud.test')->firstOrFail();
        $this->assertSame(['administrador_plataforma', null], [$administrador->rol, $administrador->organizacion_id]);
    }
}
