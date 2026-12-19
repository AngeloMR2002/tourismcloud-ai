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

/** RUC de las empresas y planes Gratis/Pro con activación manual por la plataforma. */
class PlanesEmpresaTest extends TestCase
{
    use RefreshDatabase;

    private Organizacion $empresa;

    private Usuario $plataforma;

    private Usuario $admin;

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

        $this->empresa = OrganizacionFactory::new()->create(['nombre' => 'Chimbote Tours', 'ruc' => '20600000013']);
        $this->plataforma = $this->usuario('administrador_plataforma');
        $this->admin = $this->usuario('administrador', $this->empresa);
    }

    private function usuario(string $rol, ?Organizacion $empresa = null, array $atributos = []): Usuario
    {
        return Usuario::create(UserFactory::new()->raw(['rol' => $rol, 'organizacion_id' => $empresa?->id, ...$atributos]));
    }

    /** @return array<string, string> */
    private function nuevaCuenta(string $email): array
    {
        return ['nombre' => 'Nueva', 'apellido' => 'Cuenta', 'email' => $email, 'password' => 'password123',
            'rol' => 'operador_turistico', 'estado' => 'activo'];
    }

    public function test_la_base_rechaza_rucs_mal_formados_y_pro_sin_vencimiento(): void
    {
        foreach ([['ruc' => '123'], ['ruc' => '30600000005'], ['plan' => 'pro'], ['plan' => 'gratis', 'plan_vence_el' => '2027-01-01'], ['plan' => 'oro']] as $cambio) {
            try {
                DB::transaction(fn () => DB::table('organizaciones')->where('id', $this->empresa->id)->update($cambio));
                $this->fail('La base aceptó '.json_encode($cambio));
            } catch (QueryException $excepcion) {
                $this->assertSame('23514', $excepcion->getCode());
            }
        }
    }

    public function test_la_plataforma_exige_un_ruc_valido_y_unico_al_crear_una_empresa(): void
    {
        $datos = fn (string $ruc) => [
            'nombre' => 'Huaraz Travel', 'ruc' => $ruc, 'tipo' => 'agencia_viajes',
            'administrador' => ['nombre' => 'Ana', 'apellido' => 'Q.', 'email' => 'ana@huaraz.test', 'password' => 'password123'],
        ];

        $this->actingAs($this->plataforma)->post(route('plataforma.empresas.store'), $datos('20600000014'))->assertSessionHasErrors('ruc');
        $this->post(route('plataforma.empresas.store'), $datos('20600000013'))->assertSessionHasErrors('ruc');
        $this->post(route('plataforma.empresas.store'), $datos('206-0000-0021'))->assertRedirect(route('plataforma.empresas.index'));

        $this->assertSame('20600000021', Organizacion::query()->where('nombre', 'Huaraz Travel')->value('ruc'));
        $this->get(route('plataforma.empresas.index'))->assertSee('RUC 20600000021');
    }

    public function test_solo_la_plataforma_corrige_el_ruc(): void
    {
        $configuracion = fn (array $datos) => ['nombre' => 'Chimbote Tours', 'idioma' => 'es', ...$datos];

        $this->actingAs($this->admin)->put(route('admin.empresa.actualizar'), $configuracion(['ruc' => '20600000021']))->assertSessionHasNoErrors();
        $this->assertSame('20600000013', $this->empresa->fresh()->ruc);
        $this->get(route('admin.empresa.editar'))->assertOk()->assertSee('20600000013')->assertDontSee('name="ruc"', false);

        $this->actingAs($this->plataforma)->put(route('plataforma.empresas.actualizar', $this->empresa),
            $configuracion(['slug' => $this->empresa->slug, 'ruc' => '10282882979']))->assertSessionHasNoErrors();
        $this->assertSame('10282882979', $this->empresa->fresh()->ruc);
    }

    public function test_el_plan_gratis_limita_el_personal_activo(): void
    {
        $this->usuario('operador_turistico', $this->empresa);
        $this->usuario('proveedor', $this->empresa);
        $inactivo = $this->usuario('proveedor', $this->empresa, ['estado' => 'inactivo']);

        $this->actingAs($this->admin)->post(route('admin.usuarios.store'), $this->nuevaCuenta('cuarta@chimbote.test'))
            ->assertSessionHas('error', __('company_plan.staff_limit_reached'));
        $this->assertDatabaseMissing('usuarios', ['email' => 'cuarta@chimbote.test']);

        // Una cuenta inactiva puede crearse, pero no reactivarse por encima del límite.
        $this->post(route('admin.usuarios.store'), [...$this->nuevaCuenta('inactiva@chimbote.test'), 'estado' => 'inactivo'])
            ->assertRedirect(route('admin.usuarios.index'));
        $this->patch(route('admin.usuarios.toggle-estado', $inactivo))->assertSessionHas('error', __('company_plan.staff_limit_reached'));
        $this->assertSame('inactivo', $inactivo->fresh()->estado);

        // La plataforma tampoco puede traer personal de otra empresa por encima del límite.
        $otra = OrganizacionFactory::new()->create();
        $ajeno = $this->usuario('operador_turistico', $otra);
        $this->actingAs($this->plataforma)->put(route('admin.usuarios.update', $ajeno), [
            'nombre' => $ajeno->nombre, 'apellido' => $ajeno->apellido, 'email' => $ajeno->email,
            'rol' => 'operador_turistico', 'estado' => 'activo', 'organizacion_id' => $this->empresa->id,
        ])->assertSessionHas('error', __('company_plan.staff_limit_reached'));
        $this->assertSame($otra->id, $ajeno->fresh()->organizacion_id);
    }

    public function test_la_empresa_solicita_pro_y_la_plataforma_lo_activa_con_vencimiento(): void
    {
        $this->actingAs($this->admin)->get(route('admin.empresa.editar'))->assertOk()
            ->assertSee(__('company_plan.request_button'))->assertSee(__('company_plan.staff_usage', ['count' => 1, 'limit' => 3]));
        $this->post(route('admin.empresa.plan.solicitud'))->assertSessionHas('exito');
        $this->post(route('admin.empresa.plan.solicitud'))->assertSessionHas('error');
        $this->assertNotNull($this->empresa->fresh()->pro_solicitado_at);
        $this->patch(route('plataforma.empresas.plan', $this->empresa), ['plan' => 'pro', 'plan_vence_el' => now()->addMonth()->toDateString()])
            ->assertForbidden();

        $this->actingAs($this->plataforma)->get(route('plataforma.empresas.index'))->assertSee(__('company_plan.request_badge'));
        $this->patch(route('plataforma.empresas.plan', $this->empresa), ['plan' => 'pro', 'plan_vence_el' => now()->subDay()->toDateString()])
            ->assertSessionHasErrors('plan_vence_el');
        $this->patch(route('plataforma.empresas.plan', $this->empresa), ['plan' => 'pro', 'plan_vence_el' => now()->addMonth()->toDateString()])
            ->assertSessionHas('exito');

        $empresa = $this->empresa->fresh();
        $this->assertSame(['pro', 10], [$empresa->planVigente(), $empresa->limitePersonal()]);
        $this->assertNull($empresa->pro_solicitado_at);

        foreach (['operador_turistico', 'proveedor', 'operador_turistico'] as $indice => $rol) {
            $this->actingAs($this->admin)->post(route('admin.usuarios.store'), [...$this->nuevaCuenta("pro{$indice}@chimbote.test"), 'rol' => $rol])
                ->assertRedirect(route('admin.usuarios.index'));
        }
        $this->assertSame(4, $empresa->personalActivo());
    }

    public function test_al_vencer_o_volver_a_gratis_nadie_se_desactiva_pero_no_se_suma_personal(): void
    {
        $this->empresa->update(['plan' => 'pro', 'plan_vence_el' => now()->toDateString()]);
        foreach (range(1, 3) as $indice) {
            $this->usuario('operador_turistico', $this->empresa, ['email' => "op{$indice}@chimbote.test"]);
        }
        $this->assertSame('pro', $this->empresa->fresh()->planVigente(), 'El plan rige hasta el final del día de vencimiento.');

        $this->travel(1)->days();
        $empresa = $this->empresa->fresh();
        $this->assertSame('gratis', $empresa->planVigente());
        $this->assertTrue($empresa->proVencido());
        $this->assertSame(4, $empresa->personalActivo());

        $this->actingAs($this->admin)->post(route('admin.usuarios.store'), $this->nuevaCuenta('quinta@chimbote.test'))
            ->assertSessionHas('error', __('company_plan.staff_limit_reached'));
        $operador = Usuario::query()->where('email', 'op1@chimbote.test')->firstOrFail();
        $this->put(route('admin.usuarios.update', $operador), [
            'nombre' => 'Editado', 'apellido' => $operador->apellido, 'email' => $operador->email, 'rol' => 'operador_turistico', 'estado' => 'activo',
        ])->assertRedirect(route('admin.usuarios.index'));
        $this->get(route('admin.empresa.editar'))->assertSee(__('company_plan.expired', ['date' => $empresa->plan_vence_el->format('d/m/Y')]));

        $this->actingAs($this->plataforma)->patch(route('plataforma.empresas.plan', $this->empresa), ['plan' => 'gratis', 'plan_vence_el' => '2000-01-01'])
            ->assertSessionHas('exito');
        $this->assertSame(['gratis', null], [$this->empresa->fresh()->plan, $this->empresa->fresh()->plan_vence_el]);
    }
}
