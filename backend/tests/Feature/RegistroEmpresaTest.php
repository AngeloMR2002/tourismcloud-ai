<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Mail\CodigoRecuperacion;
use App\Modules\Usuarios\Mail\EmpresaAprobada;
use App\Modules\Usuarios\Mail\EmpresaRechazada;
use App\Modules\Usuarios\Mail\RegistroConCorreoExistente;
use App\Modules\Usuarios\Mail\SolicitudEmpresaPorRevisar;
use App\Modules\Usuarios\Mail\VerificacionCorreoEmpresa;
use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use App\Modules\Usuarios\Services\RegistroEmpresas;
use Database\Factories\OrganizacionFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistroEmpresaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $plataforma;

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
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['*' => ['data' => ['data' => [], 'current_page' => 1, 'last_page' => 1]]]);
        $this->plataforma = Usuario::create(UserFactory::new()->raw(['rol' => 'administrador_plataforma', 'organizacion_id' => null]));
    }

    /** @return array<string, string> */
    private function solicitud(array $datos = []): array
    {
        return array_replace([
            'empresa_nombre' => 'Viajes Huascarán', 'ruc' => '20600000013', 'tipo' => 'agencia_viajes', 'descripcion' => 'Tours en Áncash.',
            'whatsapp' => '+51 943 000 111', 'nombre' => 'Rosa', 'apellido' => 'Quispe', 'email' => 'rosa@huascaran.test',
            'password' => 'clave-segura-1', 'password_confirmation' => 'clave-segura-1',
        ], $datos);
    }

    /** Registra una solicitud y devuelve el enlace de confirmación enviado por correo. */
    private function registrar(array $datos = []): string
    {
        $this->post('/registro-empresa', $this->solicitud($datos))->assertRedirect(route('empresa.registro.enviada'));
        $enlace = null;
        Mail::assertSent(VerificacionCorreoEmpresa::class, function (VerificacionCorreoEmpresa $correo) use (&$enlace): bool {
            $enlace = $correo->enlace;

            return true;
        });

        return $enlace;
    }

    private function empresa(): Organizacion
    {
        return Organizacion::query()->where('nombre', 'Viajes Huascarán')->firstOrFail();
    }

    public function test_la_solicitud_queda_pendiente_sin_portal_y_su_administrador_no_entra_hasta_confirmar(): void
    {
        $this->get('/registro-empresa')->assertOk()->assertSee('name="sitio_web"', false);
        $this->registrar();

        $empresa = $this->empresa();
        $administrador = $empresa->administradorInicial;
        $this->assertSame(['pendiente', 'viajes-huascaran', '51943000111'], [$empresa->estado, $empresa->slug, $empresa->whatsapp]);
        $this->assertNull($administrador->email_verified_at);
        Mail::assertSent(VerificacionCorreoEmpresa::class, fn ($correo) => $correo->hasTo('rosa@huascaran.test'));
        Mail::assertNotSent(SolicitudEmpresaPorRevisar::class);

        $this->get('/e/viajes-huascaran')->assertNotFound();
        $this->get('/')->assertDontSee('Viajes Huascarán');
        $this->post('/login', ['email' => 'rosa@huascaran.test', 'password' => 'clave-segura-1'])
            ->assertSessionHasErrors(['email' => __('auth.company_email_unverified')])->assertSessionHas('reenviar_verificacion', true);
        $this->assertGuest();
    }

    public function test_el_enlace_confirma_el_correo_una_sola_vez_y_avisa_a_la_plataforma(): void
    {
        $enlace = $this->registrar();

        $this->get($enlace)->assertOk()->assertSee(__('company_registration.verified_title'));
        $this->get($enlace)->assertOk();

        $this->assertNotNull($this->empresa()->administradorInicial->email_verified_at);
        Mail::assertSent(SolicitudEmpresaPorRevisar::class, 1);
        Mail::assertSent(SolicitudEmpresaPorRevisar::class, fn ($correo) => $correo->hasTo($this->plataforma->email));
        $this->post('/login', ['email' => 'rosa@huascaran.test', 'password' => 'clave-segura-1'])
            ->assertSessionHasErrors(['email' => __('auth.company_pending')]);
    }

    public function test_un_enlace_alterado_o_caducado_no_confirma_el_correo(): void
    {
        $enlace = $this->registrar();

        $this->get(str_replace('signature=', 'signature=0', $enlace))->assertOk()->assertSee(__('company_registration.link_invalid'));
        $otroHash = preg_replace('#/[0-9a-f]{40}\?#', '/'.str_repeat('a', 40).'?', $enlace);
        $this->get($otroHash)->assertOk()->assertSee(__('company_registration.link_invalid'));
        $this->travel(RegistroEmpresas::MINUTOS_ENLACE + 1)->minutes();
        $this->get($enlace)->assertOk()->assertSee(__('company_registration.link_invalid'));

        $this->assertNull($this->empresa()->administradorInicial->email_verified_at);
        Mail::assertNotSent(SolicitudEmpresaPorRevisar::class);
    }

    public function test_la_plataforma_aprueba_solo_solicitudes_con_el_correo_confirmado(): void
    {
        $enlace = $this->registrar();
        $empresa = $this->empresa();

        $this->actingAs($this->plataforma)->get('/plataforma/empresas?estado=pendiente')->assertOk()
            ->assertSee('Viajes Huascarán')->assertSee(__('platform_companies.awaiting_email'));
        $this->patch("/plataforma/empresas/{$empresa->id}/aprobar")->assertSessionHas('error', __('platform_companies.email_not_confirmed'));
        $this->patch("/plataforma/empresas/{$empresa->id}/estado")->assertSessionHas('error');
        $this->assertSame('pendiente', $empresa->refresh()->estado);

        auth()->logout();
        $this->get($enlace);
        $this->actingAs($this->plataforma)->patch("/plataforma/empresas/{$empresa->id}/aprobar")->assertSessionHas('exito');

        $empresa->refresh();
        $this->assertSame(['activo', $this->plataforma->id], [$empresa->estado, $empresa->revisada_por]);
        Mail::assertSent(EmpresaAprobada::class, fn ($correo) => $correo->hasTo('rosa@huascaran.test'));
        auth()->logout();
        $this->get('/e/viajes-huascaran')->assertOk();
        $this->post('/login', ['email' => 'rosa@huascaran.test', 'password' => 'clave-segura-1'])->assertRedirect(route('admin.usuarios.index'));
    }

    public function test_el_rechazo_exige_motivo_y_solo_avisa_a_correos_confirmados(): void
    {
        $enlace = $this->registrar();
        $this->registrar(['empresa_nombre' => 'Sin Confirmar', 'ruc' => '20600000021', 'email' => 'otra@huascaran.test']);
        $confirmada = $this->empresa();
        $sinConfirmar = Organizacion::query()->where('nombre', 'Sin Confirmar')->firstOrFail();
        $this->get($enlace);
        $empresaAjena = OrganizacionFactory::new()->create();
        $administradorAjeno = Usuario::create(UserFactory::new()->raw(['rol' => 'administrador', 'organizacion_id' => $empresaAjena->id]));

        $this->actingAs($administradorAjeno)->patch("/plataforma/empresas/{$confirmada->id}/rechazar", ['motivo_rechazo' => 'Datos incompletos.'])->assertForbidden();
        $this->actingAs($this->plataforma)->patch("/plataforma/empresas/{$confirmada->id}/rechazar", ['motivo_rechazo' => 'corto'])
            ->assertSessionHasErrors('motivo_rechazo');
        $this->patch("/plataforma/empresas/{$confirmada->id}/rechazar", ['motivo_rechazo' => 'No encontramos el RUC de la empresa.'])->assertSessionHas('exito');
        $this->patch("/plataforma/empresas/{$sinConfirmar->id}/rechazar", ['motivo_rechazo' => 'Solicitud sin datos reales.'])->assertSessionHas('exito');

        $this->assertSame(['rechazada', 'No encontramos el RUC de la empresa.'], [$confirmada->refresh()->estado, $confirmada->motivo_rechazo]);
        Mail::assertSent(EmpresaRechazada::class, 1);
        Mail::assertSent(EmpresaRechazada::class, fn ($correo) => $correo->hasTo('rosa@huascaran.test'));
        auth()->logout();
        $this->post('/login', ['email' => 'rosa@huascaran.test', 'password' => 'clave-segura-1'])
            ->assertSessionHasErrors(['email' => __('auth.company_rejected')]);
    }

    public function test_un_correo_ya_registrado_o_un_bot_reciben_la_misma_respuesta_sin_crear_nada(): void
    {
        Usuario::create(UserFactory::new()->raw(['rol' => 'turista', 'organizacion_id' => null, 'email' => 'rosa@huascaran.test']));

        $this->post('/registro-empresa', $this->solicitud(['email' => 'ROSA@huascaran.test']))->assertRedirect(route('empresa.registro.enviada'));
        $this->post('/registro-empresa', $this->solicitud(['empresa_nombre' => 'Bot Tours', 'email' => 'bot@spam.test', 'sitio_web' => 'http://spam.test']))
            ->assertRedirect(route('empresa.registro.enviada'));
        $this->get(route('empresa.registro.enviada'))->assertOk()->assertSee('bot@spam.test');

        $this->assertSame(0, Organizacion::query()->whereIn('nombre', ['Viajes Huascarán', 'Bot Tours'])->count());
        Mail::assertSent(RegistroConCorreoExistente::class, fn ($correo) => $correo->hasTo('rosa@huascaran.test'));
        Mail::assertNotSent(VerificacionCorreoEmpresa::class);
    }

    public function test_valida_los_datos_y_limita_los_envios_por_correo(): void
    {
        $this->post('/registro-empresa', $this->solicitud(['empresa_nombre' => '[Gana](http://x.test)', 'nombre' => 'Rosa*', 'whatsapp' => '12', 'tipo' => 'banco', 'ruc' => '10282882978']))
            ->assertSessionHasErrors(['empresa_nombre', 'nombre', 'whatsapp', 'tipo', 'ruc']);
        $this->post('/registro-empresa', $this->solicitud(['ruc' => '']))->assertSessionHasErrors('ruc');

        foreach (range(1, 3) as $intento) {
            $this->post('/registro-empresa/reenviar', ['email' => 'nadie@huascaran.test'])
                ->assertSessionHas('exito', __('company_registration.resend_done'));
        }
        $this->post('/registro-empresa/reenviar', ['email' => 'nadie@huascaran.test'])->assertSessionHasErrors('email');
        Mail::assertNotSent(VerificacionCorreoEmpresa::class);
    }

    public function test_el_reenvio_solo_envia_un_enlace_nuevo_a_solicitudes_sin_confirmar(): void
    {
        $enlace = $this->registrar();

        $this->post('/registro-empresa/reenviar', ['email' => 'rosa@huascaran.test'])->assertSessionHas('exito');
        Mail::assertSent(VerificacionCorreoEmpresa::class, 2);

        $this->get($enlace);
        $this->post('/registro-empresa/reenviar', ['email' => 'rosa@huascaran.test'])->assertSessionHas('exito');
        Mail::assertSent(VerificacionCorreoEmpresa::class, 2);
    }

    public function test_si_el_correo_falla_la_solicitud_se_guarda_y_se_avisa(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 9, 'mail.mailers.smtp.timeout' => 1]);
        Mail::swap(new MailManager(app()));

        $this->post('/registro-empresa', $this->solicitud())->assertRedirect(route('empresa.registro.enviada'));

        $this->assertSame('pendiente', $this->empresa()->estado);
        $this->get(route('empresa.registro.enviada'))->assertSee(__('company_registration.sent_failed'));
    }

    public function test_la_limpieza_borra_solicitudes_abandonadas_y_rechazos_antiguos(): void
    {
        $crear = function (string $nombre, string $estado, bool $confirmada, int $dias) {
            $empresa = OrganizacionFactory::new()->create(['nombre' => $nombre, 'estado' => $estado,
                'motivo_rechazo' => $estado === 'rechazada' ? 'Motivo de prueba.' : null,
                'revisada_at' => $estado === 'rechazada' ? now()->subDays($dias) : null]);
            $empresa->forceFill(['created_at' => now()->subDays($dias)])->save();
            Usuario::create(UserFactory::new()->raw(['rol' => 'administrador', 'organizacion_id' => $empresa->id, 'email_verified_at' => $confirmada ? now() : null]));

            return $empresa;
        };
        $abandonada = $crear('Abandonada', 'pendiente', false, 8);
        $reciente = $crear('Reciente', 'pendiente', false, 2);
        $enRevision = $crear('En revisión', 'pendiente', true, 20);
        $rechazoAntiguo = $crear('Rechazo antiguo', 'rechazada', true, 31);
        $rechazoReciente = $crear('Rechazo reciente', 'rechazada', true, 5);

        $this->artisan('empresas:limpiar-solicitudes')->assertSuccessful();

        $this->assertSame(
            [$reciente->id, $enRevision->id, $rechazoReciente->id],
            Organizacion::query()->whereIn('id', [$abandonada->id, $reciente->id, $enRevision->id, $rechazoAntiguo->id, $rechazoReciente->id])->orderBy('id')->pluck('id')->all(),
        );
        $this->assertSame(0, Usuario::query()->whereIn('organizacion_id', [$abandonada->id, $rechazoAntiguo->id])->count());
    }

    public function test_los_correos_se_renderizan_en_espanol_e_ingles(): void
    {
        $empresa = OrganizacionFactory::new()->create(['nombre' => 'Viajes Huascarán', 'slug' => 'viajes-huascaran', 'motivo_rechazo' => 'Falta el RUC.', 'estado' => 'rechazada']);
        $administrador = Usuario::create(UserFactory::new()->raw(['rol' => 'administrador', 'organizacion_id' => $empresa->id, 'nombre' => 'Rosa']));
        $correos = [
            new VerificacionCorreoEmpresa($administrador, $empresa, 'https://tourismcloud.test/enlace'),
            new SolicitudEmpresaPorRevisar($empresa, $administrador),
            new EmpresaAprobada($empresa, $administrador),
            new EmpresaRechazada($empresa, $administrador),
            new RegistroConCorreoExistente,
            new CodigoRecuperacion('123456'),
        ];

        foreach (['es' => 'Hola, Rosa', 'en' => 'Hello, Rosa'] as $idioma => $saludo) {
            foreach ($correos as $correo) {
                $html = $correo->locale($idioma)->render();
                $this->assertStringNotContainsString('company_registration.', $html, $correo::class);
            }
            $this->assertStringContainsString($saludo, (clone $correos[0])->locale($idioma)->render());
        }
        $this->assertStringContainsString('/e/viajes-huascaran', $correos[2]->render());
        $this->assertStringContainsString('Falta el RUC.', $correos[3]->render());
        $this->assertStringContainsString('123456', $correos[5]->render());
    }
}
