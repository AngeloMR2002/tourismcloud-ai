<?php

namespace Tests\Feature;

use App\Modules\Preferencias\Models\PreferenciaTurista;
use App\Modules\Preferencias\Services\PreferenciaService;
use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RecomendacionesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('t', 32)),
            'session.driver' => 'array',
            'itinerary.preferencias_remotas' => false,
            'catalogo.url' => 'https://catalogo.test',
            'catalogo.identidad.secreto' => str_repeat('c', 32),
            'services.ai.url' => 'https://ai.test',
        ]);
        Http::preventStrayRequests();
    }

    public function test_el_modulo_solo_permite_acceso_a_turistas_autenticados(): void
    {
        $this->get(route('recomendaciones.index'))->assertRedirect(route('login'));

        foreach (['administrador', 'operador_turistico', 'proveedor'] as $rol) {
            $this->actingAs($this->usuario($rol))
                ->get(route('recomendaciones.index'))
                ->assertForbidden();
        }
    }

    public function test_sin_preferencias_invita_a_registrarlas_sin_consultar_el_catalogo_ni_ia(): void
    {
        Http::fake();
        $this->mock(PreferenciaService::class)->shouldReceive('obtenerDelTurista')->once()->with(42)->andReturnNull();

        $this->actingAs($this->usuario('turista'))->get(route('recomendaciones.index'))
            ->assertOk()
            ->assertSee('Configurar preferencias')
            ->assertSee('Registra tus preferencias para brindarte las mejores opciones')
            ->assertDontSee('Aún no hay recomendaciones disponibles')
            ->assertViewHas('recomendacionesAtractivos', fn ($filas): bool => $filas->isEmpty())
            ->assertViewHas('recomendacionesActividades', fn ($filas): bool => $filas->isEmpty());

        Http::assertNothingSent();
    }

    public function test_con_preferencias_y_sin_resultados_muestra_el_estado_vacio(): void
    {
        $preferencia = new PreferenciaTurista;
        $preferencia->setRelation('categorias', collect());
        $this->mock(PreferenciaService::class)->shouldReceive('obtenerDelTurista')->once()->with(42)->andReturn($preferencia);

        $this->actingAs($this->usuario('turista'))->get(route('recomendaciones.index'))
            ->assertOk()
            ->assertSee('Aún no hay recomendaciones disponibles')
            ->assertDontSee('Registra tus preferencias para brindarte las mejores opciones');
    }

    public function test_envia_preferencias_y_candidatos_activos_a_ia_y_muestra_su_ranking(): void
    {
        $categoria = ['id' => '1', 'nombre' => 'Naturaleza'];
        $preferencia = new PreferenciaTurista(['presupuesto_max' => 100, 'dias_disponibles' => 1]);
        $preferencia->setRelation('categorias', collect([(object) $categoria]));
        $this->mock(PreferenciaService::class)->shouldReceive('obtenerDelTurista')->once()->with(42)->andReturn($preferencia);

        $activo = ['estado' => 'activo', 'destino' => ['nombre' => 'Cusco', 'estado' => 'activo']];
        $atractivo = ['id' => '2', 'nombre' => 'Reserva natural', 'costo_entrada' => 10, 'categorias' => [$categoria]] + $activo;
        $actividad = ['id' => '3', 'nombre' => 'Caminata en la reserva', 'costo' => 50, 'duracion_estimada_min' => 2880, 'categorias' => [$categoria]] + $activo;
        $economica = ['id' => '4', 'nombre' => 'Paseo por el valle', 'costo' => 20, 'destino' => ['nombre' => 'Otro destino', 'estado' => 'activo']] + $activo;
        $inactiva = ['id' => '5', 'nombre' => 'Actividad inactiva', 'estado' => 'inactivo'] + $activo;
        $destinoInactivo = ['id' => '6', 'nombre' => 'Destino inactivo', 'destino' => ['estado' => 'inactivo']] + $activo;

        $pagina = fn (array $filas): array => ['data' => ['data' => $filas, 'current_page' => 1, 'last_page' => 1]];
        $url = 'https://ai.test/api/ia/recomendaciones';
        Http::fake([
            'https://catalogo.test/api/consulta-catalogo/atractivo*' => $pagina([$atractivo, $destinoInactivo]),
            'https://catalogo.test/api/consulta-catalogo/actividad*' => $pagina([$economica, $actividad, $inactiva]),
            $url => ['data' => [
                'atractivos' => [['id' => '2', 'intereses' => ['Naturaleza'], 'dentroPresupuesto' => true]],
                'actividades' => [
                    ['id' => '3', 'intereses' => ['Naturaleza'], 'dentroPresupuesto' => true],
                    ['id' => '4', 'intereses' => [], 'dentroPresupuesto' => true],
                ],
            ]],
        ]);

        $this->actingAs($this->usuario('turista'))->get(route('recomendaciones.index'))
            ->assertOk()
            ->assertSeeInOrder(['Reserva natural', 'Caminata en la reserva', 'Paseo por el valle'])
            ->assertSee('Interés: Naturaleza')
            ->assertSee('Dentro de tu presupuesto')
            ->assertDontSee('Actividad inactiva')
            ->assertDontSee('Destino inactivo')
            ->assertDontSee('Duración adecuada para tu viaje');

        Http::assertSent(fn (Request $peticion): bool => $peticion->url() === $url
            && $peticion['categorias'] === ['1']
            && (float) $peticion['presupuesto'] === 100.0
            && array_column($peticion['atractivos'], 'id') === ['2']
            && array_column($peticion['actividades'], 'id') === ['4', '3']);
    }

    private function usuario(string $rol): Usuario
    {
        $usuario = new Usuario(UserFactory::new()->raw(['rol' => $rol, 'estado' => 'activo']));
        $usuario->forceFill(['id' => 42]);
        $usuario->exists = true;

        return $usuario;
    }
}
