<?php

namespace Tests\Feature;

use App\Modules\Usuarios\Models\Usuario;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ItinerarioPersonalizadoTest extends TestCase
{
    use RefreshDatabase;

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
        $this->usarPortalDePrueba();
    }

    public function test_el_turista_genera_revisa_descarta_y_confirma_la_propuesta_seleccionada(): void
    {
        // Plan Pro: estas pruebas generan más propuestas que la cuota semanal del plan Gratis.
        $turista = (new Usuario)->forceFill(UserFactory::new()->raw([
            'id' => 42, 'rol' => 'turista', 'estado' => 'activo', 'plan' => 'pro', 'plan_vence_el' => now()->addMonth()->toDateString(),
        ]));
        $turista->save();
        $this->withoutVite();
        $this->actingAs($turista);
        config([
            'catalogo.url' => 'https://catalogo.test',
            'catalogo.identidad.secreto' => str_repeat('c', 32),
            'services.ai.url' => 'https://ai.test',
            'services.ai.secreto' => self::SECRETO_IA,
            'itinerary.url' => 'https://itinerary.test',
            'itinerary.secreto' => str_repeat('i', 32),
        ]);
        $id = '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6';
        $otroId = '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d7';
        $ia = 'https://ai.test/api/ia/itinerarios';
        $lectura = $ia.'/propuestas/'.$id;
        $guardado = 'https://itinerary.test/api/turista/itinerarios/propuestas/aceptar';
        $resultado = [
            'destino_id' => '4',
            'estado_propuesta' => 'completa',
            'presupuesto_maximo_aplicado' => null,
            'costo_total_estimado' => null,
            'dias' => [['numero_dia' => 1, 'fecha' => '2026-12-10', 'items' => [[
                'entidad_tipo' => 'atractivo', 'entidad_id' => '11', 'hora_inicio' => '09:00',
                'hora_fin' => '10:00', 'costo_estimado' => null,
            ]]]],
            'advertencias' => [],
        ];
        $contexto = [
            'preferencias' => ['turista_id' => '42', 'presupuesto_max' => '450.00'],
            'reglas_composicion' => ['separacion_visitas_min' => 30],
        ];
        Http::preventStrayRequests();
        Http::fake([
            'https://itinerary.test/api/turista/contexto-generacion' => Http::response(['data' => $contexto]),
            'https://catalogo.test/api/catalogo/destinos*' => $this->pagina([['id' => '4', 'nombre' => 'Cusco', 'estado' => 'activo']]),
            'https://catalogo.test/api/consulta-catalogo/categoria*' => $this->pagina([]),
            'https://catalogo.test/api/consulta-catalogo/atractivo*' => $this->pagina([['id' => '11', 'nombre' => 'Sacsayhuamán']]),
            $ia.'/generar' => Http::sequence()
                ->push(['solicitud_id' => $id, 'resultado' => $resultado], 201)
                ->push(['solicitud_id' => $otroId, 'resultado' => $resultado], 201),
            $lectura.'/establecimientos' => Http::response(['data' => [
                'mensaje' => 'Fuera del presupuesto', 'establecimientos' => [['id' => '7', 'nombre' => 'Restaurante del valle', 'tipo' => 'restaurante']],
            ]]),
            $lectura => Http::response(['data' => $resultado]),
            $guardado => Http::response(['data' => ['id' => '30']], 201),
        ]);
        $pantalla = route('itinerarios.personalizado');
        $cuerpo = ['destino_id' => '4', 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10', 'indicaciones' => 'Visitar sitios históricos',
            'presupuesto_maximo' => 120, 'jornada_preferida' => 'manana',
            'contexto' => ['preferencias' => ['turista_id' => '42', 'presupuesto_max' => '99999'], 'reglas_composicion' => []]];
        $cookie = ['Cookie' => config('session.cookie').'=sesion'];

        $this->get($pantalla)->assertOk()->assertSee('Indicaciones para tu viaje')
            // Aviso de carga, oculto hasta enviar el formulario (resources/js/app.js).
            ->assertSee('data-estado-envio hidden role="status" aria-live="polite"', false)
            ->assertSee('data-texto-enviando="Generando itinerario…"', false)
            ->assertDontSee('name="presupuesto_maximo"', false)
            ->assertDontSee('name="jornada_preferida"', false);
        foreach ([$id, $otroId] as $propuesta) {
            $this->post(route('itinerarios.personalizado.generar'), $cuerpo, $cookie)->assertRedirect(route('itinerarios.personalizado', $propuesta))
                ->assertSessionHas('propuestas_ia.42.'.$propuesta);
        }
        Http::assertNotSent(fn (Request $request): bool => $request->url() === $lectura.'/establecimientos' || $request->url() === $guardado);
        Http::assertSent(fn (Request $request): bool => $request->url() === $ia.'/generar'
            && $request['destino_id'] === 4 && $request['indicaciones'] === $cuerpo['indicaciones']
            && ! array_key_exists('presupuesto_maximo', $request->data())
            && ! array_key_exists('jornada_preferida', $request->data())
            && $request['contexto'] === $contexto && $request['organizacion_id'] === 1
            && $this->afirmacionIA($request)?->org === null);

        $this->get(route('itinerarios.personalizado', $id), $cookie)->assertOk()
            ->assertSee('<dialog id="detalle-propuesta"', false)
            ->assertSee('role="tablist"', false)
            ->assertSee('aria-controls="panel-itinerario"', false)
            ->assertSee('aria-controls="panel-establecimientos"', false)
            ->assertSee('Sacsayhuamán')->assertSee('Restaurantes')->assertSee('Restaurante del valle')
            ->assertSee(route('catalogo.establecimientos.show', 7))
            ->assertSee('Fuera del presupuesto')
            ->assertSee('id="confirmar-propuesta"', false);
        $this->delete(route('itinerarios.personalizado.descartar', $otroId))->assertRedirect($pantalla)
            ->assertSessionMissing('propuestas_ia.42.'.$otroId);
        $this->post(route('itinerarios.personalizado.confirmar', $id), [
            'nombre' => 'Viaje a Cusco',
            'costos_estimados' => [['numero_dia' => '1', 'numero_visita' => '1', 'costo_estimado' => '50.00']],
        ], $cookie)->assertRedirect(route('itinerarios.show', 30))->assertSessionMissing('propuestas_ia.42.'.$id);
        Http::assertSent(fn (Request $request): bool => $request->url() === $guardado
            && $request['propuesta_id'] === $id && $request['dias'][0]['items'][0]['costo_estimado'] === '50.00');
    }

    private function pagina(array $filas): array
    {
        return ['data' => ['data' => $filas, 'current_page' => 1, 'last_page' => 1]];
    }
}
