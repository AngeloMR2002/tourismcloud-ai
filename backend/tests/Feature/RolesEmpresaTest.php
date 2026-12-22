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

    public function test_la_base_exige_empresa_al_personal_y_la_prohibe_al_turista(): void
    {
        foreach ([['administrador', null], ['proveedor', null], ['turista', $this->antonella->id]] as [$rol, $empresa]) {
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

        $this->actingAs($this->adminAntonella)->get(route('admin.usuarios.index'))
            ->assertOk()->assertSee(__('ui.role_administrador'))->assertDontSee('ui.role_');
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

        foreach (['turista'] as $rol) {
            $this->post(route('admin.usuarios.store'), $this->datosUsuario(['email' => "{$rol}@tourismcloud.test", 'rol' => $rol]))
                ->assertSessionHasErrors('rol');
        }
    }

    public function test_un_administrador_no_puede_cambiarse_de_rol_ni_de_empresa(): void
    {
        $this->usuario('administrador', $this->antonella);

        $this->actingAs($this->adminAntonella)->put(route('admin.usuarios.update', $this->adminAntonella), $this->datosUsuario([
            'email' => $this->adminAntonella->email, 'rol' => 'operador_turistico',
        ]))->assertSessionHas('error', __('admin_users.self_role_error'));

        $this->assertSame('administrador', $this->adminAntonella->fresh()->rol);
    }

    public function test_el_personal_de_una_empresa_desactivada_pierde_el_acceso(): void
    {
        $this->antonella->update(['estado' => 'inactivo']);

        $this->post(route('login.post'), ['email' => $this->adminAntonella->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('auth.company_inactive')]);
        $this->assertGuest();

        $this->actingAs($this->adminAntonella)->get(route('admin.usuarios.index'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_el_destino_solo_se_asigna_a_un_operador_de_la_misma_empresa(): void
    {
        $operadorAjeno = $this->usuario('operador_turistico', $this->andes);

        $this->actingAs($this->adminAntonella)->post(route('admin.destinos.store'), [
            'nombre' => 'Caraz', 'pais' => 'Perú', 'estado' => 'activo', 'operador_id' => $operadorAjeno->id,
        ])->assertSessionHasErrors('operador_id');
    }

    public function test_el_administrador_no_se_desactiva_ni_se_elimina_a_si_mismo(): void
    {
        $otroAdministrador = $this->usuario('administrador', $this->antonella);

        $this->actingAs($this->adminAntonella)->patch(route('admin.usuarios.toggle-estado', $this->adminAntonella))
            ->assertSessionHas('error', __('admin_users.self_deactivate_error'));
        $this->delete(route('admin.usuarios.destroy', $this->adminAntonella))
            ->assertSessionHas('error', __('admin_users.self_delete_error'));

        $this->patch(route('admin.usuarios.toggle-estado', $otroAdministrador))->assertSessionHas('exito');
        $this->assertSame(['activo', 'inactivo'], [$this->adminAntonella->fresh()->estado, $otroAdministrador->fresh()->estado]);
    }

    public function test_la_configuracion_de_ia_es_del_administrador_de_la_empresa(): void
    {
        foreach (['operador_turistico', 'proveedor'] as $rol) {
            $this->actingAs($this->usuario($rol, $this->antonella))->get(route('admin.ia.configuracion.editar'))->assertForbidden();
        }
        $this->actingAs($this->usuario('turista'))->get(route('admin.ia.configuracion.editar'))->assertForbidden();
    }
}
