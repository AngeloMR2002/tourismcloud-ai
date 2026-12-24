<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ActividadesRutasTest extends TestCase
{
    use RefreshDatabase;

    public function refreshApplication(): void
    {
        parent::refreshApplication();
        if (config('database.default') !== 'pgsql' || ! str_ends_with((string) config('database.connections.pgsql.database'), '_test')) {
            throw new \RuntimeException('Las pruebas requieren una base PostgreSQL exclusiva.');
        }
    }

    public function test_gestion_exige_autenticacion_y_rol_real(): void
    {
        Http::preventStrayRequests();

        foreach (['actividades', 'rutas'] as $modulo) {
            $this->get(route('operador.'.$modulo.'.index'))->assertRedirect(route('login'));
        }
        $turista = Usuario::create(UserFactory::new()->raw());
        $this->actingAs($turista);
        foreach (['actividades', 'rutas'] as $modulo) {
            $this->get(route('operador.'.$modulo.'.index'))->assertForbidden();
        }
        $operador = Usuario::create(UserFactory::new()->raw(['rol' => 'operador_turistico', 'estado' => 'inactivo']));
        $this->actingAs($operador)->get(route('operador.actividades.index'))->assertRedirect(route('login'));
        Http::assertNothingSent();
    }
}
