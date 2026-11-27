<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LimiteIntentosAutenticacionTest extends TestCase
{
    use RefreshDatabase;

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql' || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Las pruebas requieren una base PostgreSQL exclusiva.');
        }
    }

    public function test_bloquea_el_login_tras_cinco_fallos_aunque_luego_la_contrasena_sea_correcta(): void
    {
        $this->freezeTime();
        Event::fake([Lockout::class]);
        $turista = $this->turista();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $turista->email, 'password' => 'incorrecta'])
                ->assertSessionHasErrors(['email' => __('auth.invalid_credentials')]);
        }

        $this->post('/login', ['email' => $turista->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => __('auth.throttle', ['seconds' => 60])]);
        $this->assertGuest();
        Event::assertDispatched(Lockout::class);
    }

    public function test_un_inicio_de_sesion_correcto_reinicia_los_fallos_de_la_cuenta(): void
    {
        $turista = $this->turista();

        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', ['email' => $turista->email, 'password' => 'incorrecta']);
        }
        $this->post('/login', ['email' => $turista->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
        $this->post('/logout');

        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', ['email' => $turista->email, 'password' => 'incorrecta']);
        }
        $this->post('/login', ['email' => $turista->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_limita_los_intentos_desde_una_ip_contra_distintas_cuentas(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 20; $i++) {
            $this->post('/login', ['email' => "cuenta{$i}@example.test", 'password' => 'incorrecta'])
                ->assertSessionHasErrors(['email' => __('auth.invalid_credentials')]);
        }

        $this->post('/login', ['email' => 'otra@example.test', 'password' => 'incorrecta'])
            ->assertSessionHasErrors(['email' => __('auth.throttle', ['seconds' => 60])]);
    }

    public function test_limita_el_envio_de_codigos_de_recuperacion_por_correo(): void
    {
        $this->freezeTime();
        Mail::fake();
        $turista = $this->turista();

        for ($i = 0; $i < 3; $i++) {
            $this->post('/recuperar-password', ['email' => $turista->email])->assertRedirect(route('password.verify'));
        }

        $this->post('/recuperar-password', ['email' => $turista->email])
            ->assertSessionHasErrors(['email' => __('auth.throttle', ['seconds' => 900])]);
    }

    public function test_el_codigo_de_recuperacion_se_invalida_tras_cinco_intentos_fallidos(): void
    {
        $turista = $this->turista();
        DB::table('password_reset_tokens')->insert(['email' => $turista->email, 'token' => '123456', 'created_at' => now()]);
        $datos = ['email' => $turista->email, 'password' => 'nueva-clave-segura', 'password_confirmation' => 'nueva-clave-segura'];

        for ($i = 0; $i < 4; $i++) {
            $this->post('/verificar-codigo', $datos + ['code' => '000000'])
                ->assertSessionHas('error', __('auth.code_invalid_or_expired'));
        }
        $this->post('/verificar-codigo', $datos + ['code' => '000000'])
            ->assertSessionHas('error', __('auth.code_attempts_exceeded'));

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $turista->email]);
        $this->post('/verificar-codigo', $datos + ['code' => '123456'])
            ->assertSessionHas('error', __('auth.code_attempts_exceeded'));
        $this->assertTrue(Hash::check('password', $turista->fresh()->password));
    }

    private function turista(): Usuario
    {
        return Usuario::create(UserFactory::new()->raw(['rol' => 'turista', 'estado' => 'activo']));
    }
}
