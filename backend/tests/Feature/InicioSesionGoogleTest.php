<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

class InicioSesionGoogleTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{request: RequestInterface}> */
    private array $peticionesGoogle = [];

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql' || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Las pruebas requieren una base PostgreSQL exclusiva.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google' => [
            'client_id' => 'cliente-de-prueba',
            'client_secret' => 'secreto-de-prueba',
            'redirect' => 'http://localhost/auth/google/callback',
        ]]);
    }

    public function test_guarda_el_state_en_la_sesion_al_redirigir_a_google(): void
    {
        $respuesta = $this->get('/auth/google')->assertRedirect();

        parse_str((string) parse_url($respuesta->headers->get('Location'), PHP_URL_QUERY), $parametros);
        $this->assertSame(session('state'), $parametros['state']);
        $this->assertSame('http://localhost/auth/google/callback', $parametros['redirect_uri']);
    }

    public function test_rechaza_el_callback_si_el_state_no_coincide_con_la_sesion(): void
    {
        $this->simularGoogle();

        $this->withSession(['state' => 'state-de-la-sesion'])
            ->get('/auth/google/callback?state=state-de-otro&code=codigo')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', __('auth.google_failed'));

        $this->assertGuest();
        $this->assertSame([], $this->peticionesGoogle);
        $this->assertSame(0, Usuario::count());
    }

    public function test_inicia_sesion_y_crea_al_turista_si_el_state_coincide(): void
    {
        $this->simularGoogle();

        $this->withSession(['state' => 'state-valido'])
            ->get('/auth/google/callback?state=state-valido&code=codigo')
            ->assertRedirect(route('catalogo.atractivos.index'));

        $usuario = Usuario::sole();
        $this->assertAuthenticatedAs($usuario);
        $this->assertSame(['ana@example.com', 'google-123', 'turista'], [$usuario->email, $usuario->google_id, $usuario->rol]);
        $this->assertCount(2, $this->peticionesGoogle);
    }

    private function simularGoogle(): void
    {
        $pila = HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode(['access_token' => 'token-de-prueba', 'expires_in' => 3600])),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'sub' => 'google-123', 'name' => 'Ana Pérez', 'email' => 'ana@example.com', 'email_verified' => true,
            ])),
        ]));
        $pila->push(Middleware::history($this->peticionesGoogle));

        // Se construye al atender el callback, para que el proveedor use la petición con sesión.
        Socialite::extend('google', fn (): GoogleProvider => Socialite::buildProvider(GoogleProvider::class, config('services.google'))
            ->setHttpClient(new Client(['handler' => $pila])));
    }
}
