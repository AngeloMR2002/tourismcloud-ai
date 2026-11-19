<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PreferenciasItineraryTest extends TestCase
{
    use RefreshDatabase;

    public function refreshApplication(): void
    {
        parent::refreshApplication();

        if (config('database.default') !== 'pgsql' || ! str_ends_with(config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Las pruebas requieren una base PostgreSQL exclusiva.');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'itinerary.preferencias_remotas' => true,
            'itinerary.url' => 'https://itinerary.test',
            'itinerary.secreto' => bin2hex(random_bytes(32)),
        ]);
        Http::preventStrayRequests();
    }

    public function test_el_turista_envia_identidad_firmada_y_consulta_la_preferencia_remota(): void
    {
        $turista = Usuario::create(UserFactory::new()->raw(['rol' => 'turista', 'estado' => 'activo']));
        $ruta = '/api/turista/preferencias/mia';

        Http::fake(['https://itinerary.test'.$ruta => Http::sequence()
            ->push(['data' => []], 201)
            ->push(['data' => [
                'id' => '20', 'turista_id' => (string) $turista->id, 'presupuesto_max' => '500.00',
                'dias_disponibles' => 3, 'hora_inicio_preferida' => null, 'hora_fin_preferida' => null,
                'categorias' => [['id' => '7', 'nombre' => 'Naturaleza']],
            ]])]);

        $this->actingAs($turista)->post(route('preferencias.store'), [
            'turista_id' => '999999', 'presupuesto_max' => 500, 'dias_disponibles' => 3, 'categorias' => [7],
        ])->assertSessionHasNoErrors()->assertRedirect(route('preferencias.turista', $turista->id));

        $this->get(route('preferencias.turista', $turista->id))->assertOk()->assertSee('Naturaleza');
        $this->get(route('preferencias.turista', $turista->id + 1))->assertForbidden();

        Http::assertSent(function (Request $request) use ($ruta, $turista): bool {
            if ($request->method() !== 'PUT') {
                return false;
            }

            $token = substr($request->header('Authorization')[0], strlen('Bearer '));
            $claims = JWT::decode($token, new Key(config('itinerary.secreto'), 'HS256'));

            return $claims->sub === (string) $turista->id && $claims->rol === 'turista'
                && $claims->aud === 'tourismcloud-itinerary' && $claims->target === $ruta
                && $claims->body_sha256 === hash('sha256', $request->body())
                && ! array_key_exists('turista_id', $request->data());
        });

        Http::assertSentCount(2);
        $this->assertDatabaseCount('preferencias_turista', 0);
    }

    public function test_el_administrador_recibe_el_conflicto_como_error_de_formulario(): void
    {
        $admin = Usuario::create(UserFactory::new()->raw(['rol' => 'administrador', 'estado' => 'activo']));
        $turista = Usuario::create(UserFactory::new()->raw(['rol' => 'turista', 'estado' => 'activo']));
        Http::fake(['https://itinerary.test/api/admin/preferencias/20' => Http::response([
            'error' => ['codigo' => 'turista_ya_tiene_preferencia'],
        ], 409)]);

        $this->actingAs($admin)->from(route('preferencias.edit', 20))->put(route('preferencias.update', 20), [
            'turista_id' => $turista->id, 'presupuesto_max' => 500, 'dias_disponibles' => 3,
        ])->assertRedirect(route('preferencias.edit', 20))->assertSessionHasErrors('turista_id');
    }

    public function test_el_proveedor_puede_ver_las_tendencias_remotas(): void
    {
        $proveedor = Usuario::create(UserFactory::new()->raw(['rol' => 'proveedor', 'estado' => 'activo']));
        Http::fake(['https://itinerary.test/api/proveedor/preferencias/recientes' => Http::response(['data' => [
            'total' => 2, 'presupuestos' => [], 'duraciones' => [['dias' => 3, 'cantidad' => 1]],
            'categorias' => [['nombre' => 'Naturaleza', 'cantidad' => 1]],
        ]])]);

        $this->actingAs($proveedor)->get(route('preferencias.recientes'))
            ->assertOk()->assertSee('Naturaleza')->assertSee('width: 50%', false);
    }
}
