<?php

namespace Tests\Feature;

use Database\Seeders\ItinerarySeeder;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\ItineraryPostgresTestCase;

class ItinerariosPostgresTest extends ItineraryPostgresTestCase
{
    private const RUTA = '/api/turista/itinerarios';

    public function test_el_seeder_usa_los_ids_de_catalogo_y_conserva_los_datos_en_una_segunda_carga(): void
    {
        config(['itinerary_demo.turista_id' => '42']);
        $filtros = '?activos=1&destino_id=91';
        $url = 'https://catalogo.test/api/consulta-catalogo/';
        $categorias = [
            ['id' => '31', 'nombre' => 'Playas'],
            ['id' => '32', 'nombre' => 'Cultura e historia'],
        ];
        Http::fake([
            $url.'destino?activos=1&organizacion_id=1' => $this->pagina([['id' => '91', 'nombre' => 'Chimbote', 'organizacion_id' => '1']]),
            $url.'atractivo'.$filtros => $this->pagina([
                ['id' => '51', 'nombre' => 'Malecón de Chimbote', 'costo_entrada' => '0.00'],
                ['id' => '52', 'nombre' => 'Cerro de la Juventud', 'costo_entrada' => '0.00'],
            ]),
            $url.'actividad'.$filtros => $this->pagina([['id' => '61', 'nombre' => 'City Tour Chimbote y Nuevo Chimbote', 'costo' => '35.00']]),
            $url.'establecimiento'.$filtros => $this->pagina([['id' => '71', 'nombre' => 'Salón de la Causa']]),
            $url.'categoria' => $this->pagina($categorias),
            $url.'categoria?ids*' => $this->pagina($categorias),
        ]);

        $this->seed(ItinerarySeeder::class);
        DB::table('preferencias_turista')->where('turista_id', 42)->update(['presupuesto_max' => '160.00']);
        $this->seed(ItinerarySeeder::class);

        $this->assertDatabaseCount('preferencias_turista', 1);
        $this->assertDatabaseCount('preferencia_categoria', 2);
        $this->assertDatabaseCount('itinerarios', 1);
        $this->assertDatabaseCount('itinerario_dias', 2);
        $this->assertDatabaseCount('itinerario_items', 4);

        Http::assertSent(function (Request $request) use ($url): bool {
            if ($request->url() !== $url.'categoria') {
                return false;
            }

            $token = substr($request->header('Authorization')[0], 7);
            $identidad = JWT::decode($token, new Key($this->secretoCatalogo, 'HS256'));

            return $identidad->target === '/api/consulta-catalogo/categoria' && $identidad->sub === '42';
        });

        $id = DB::table('itinerarios')->value('id');
        $this->enviar('GET', '/api/turista/preferencias/mia')->assertOk()
            ->assertJsonPath('data.presupuesto_max', '160.00')
            ->assertJsonFragment(['id' => '31', 'nombre' => 'Playas']);
        $this->enviar('GET', self::RUTA.'/agenda')->assertOk()->assertJsonPath('total_programados', 1);
        $this->enviar('GET', self::RUTA.'/'.$id)->assertOk()
            ->assertJsonPath('data.destino_id', '91')
            ->assertJsonPath('data.dias_itinerario.0.items.0.entidad_id', '61')
            ->assertJsonPath('data.dias_itinerario.1.items.0.entidad_id', '52')
            ->assertJsonPath('data.dias_itinerario.0.items.0.hora_inicio', '09:00')
            ->assertJsonPath('data.costo_total_estimado', '70.00');
        $this->assertTrue(Carbon::parse(DB::table('itinerario_dias')->where('numero_dia', 1)->value('fecha'))->isTuesday());
    }

    public function test_el_seeder_usa_el_turista_demo_del_backend_si_la_variable_esta_vacia(): void
    {
        config(['itinerary_demo.turista_id' => '']);
        $destinos = 'https://catalogo.test/api/consulta-catalogo/destino?activos=1&organizacion_id=1';
        Http::fake([$destinos => $this->pagina([])]);

        try {
            $this->seed(ItinerarySeeder::class);
            $this->fail('Se esperaba que faltara el destino demo en Catálogo.');
        } catch (RuntimeException $error) {
            $this->assertSame('Se esperaba un único recurso activo «Chimbote» en Catálogo. Revisa CatalogoSeeder.', $error->getMessage());
        }

        Http::assertSent(function (Request $request) use ($destinos): bool {
            $token = substr($request->header('Authorization')[0], 7);

            return $request->url() === $destinos
                && JWT::decode($token, new Key($this->secretoCatalogo, 'HS256'))->sub === '4';
        });
    }

    public function test_el_seeder_exige_un_turista_explicito_fuera_de_local_aunque_la_variable_este_vacia(): void
    {
        config(['itinerary_demo.turista_id' => '']);
        $this->app['env'] = 'production';
        Http::fake();

        try {
            $this->app->call([$this->app->make(ItinerarySeeder::class), 'run']);
            $this->fail('Se esperaba que faltara el turista demo.');
        } catch (RuntimeException $error) {
            $this->assertSame('Configura ITINERARY_DEMO_TURISTA_ID con el ID de un turista de prueba de backend.', $error->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_revalida_la_disponibilidad_de_una_actividad_al_aceptar_la_propuesta(): void
    {
        $actividad = ['id' => '11', 'nombre' => 'Caminata', 'destino_id' => '7', 'estado' => 'activo', 'costo' => '8.00',
            'horarios_configurados' => false, 'horarios' => []];
        Http::fake(function (Request $request) use (&$actividad) {
            return str_contains($request->url(), '/destino?') ? $this->pagina([$this->destino()]) : $this->pagina([$actividad]);
        });
        $datos = [
            'propuesta_id' => '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6', 'nombre' => 'Mi viaje', 'destino_id' => '7',
            'presupuesto_maximo_aplicado' => '20.00',
            'dias' => [['fecha' => '2026-11-16', 'items' => [[
                'entidad_tipo' => 'actividad', 'entidad_id' => '11', 'hora_inicio' => '10:00', 'hora_fin' => '11:00', 'costo_estimado' => '8.00',
            ]]]],
        ];
        $ruta = self::RUTA.'/propuestas/aceptar';
        $campo = 'dias.0.items.0.hora_inicio';

        $this->enviar('POST', $ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors($campo);
        $actividad['horarios_configurados'] = true;
        $this->enviar('POST', $ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors($campo);
        $actividad['horarios'] = ['lunes' => ['abre' => '10:30', 'cierra' => '12:00']];
        $this->enviar('POST', $ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors($campo);
        $this->assertDatabaseCount('itinerarios', 0);

        $actividad['horarios']['lunes']['abre'] = '10:00';
        $this->enviar('POST', $ruta, $datos)->assertCreated()->assertJsonPath('data.dias_itinerario.0.items.0.entidad_tipo', 'actividad');
    }

    public function test_guarda_la_estimacion_de_un_establecimiento_sin_tarifa_fija(): void
    {
        Http::fake(fn (Request $request) => str_contains($request->url(), '/destino?')
            ? $this->pagina([$this->destino()])
            : $this->pagina([['id' => '11', 'nombre' => 'Restaurante', 'destino_id' => '7', 'estado' => 'activo']]));
        $datos = [
            'propuesta_id' => '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6',
            'nombre' => 'Mi viaje',
            'destino_id' => '7',
            'presupuesto_maximo_aplicado' => null,
            'dias' => [['fecha' => '2026-11-16', 'items' => [[
                'entidad_tipo' => 'establecimiento', 'entidad_id' => '11',
                'hora_inicio' => '12:00', 'hora_fin' => '13:00', 'costo_estimado' => null,
            ]]]],
        ];
        $ruta = self::RUTA.'/propuestas/aceptar';

        $this->enviar('POST', $ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors('dias.0.items.0.costo_estimado');
        $this->assertDatabaseCount('itinerarios', 0);

        $datos['dias'][0]['items'][0]['costo_estimado'] = '50.00';
        $this->enviar('POST', $ruta, $datos)->assertCreated()->assertJsonPath('data.costo_total_estimado', '50.00');
        $this->assertDatabaseHas('itinerario_items', ['entidad_tipo' => 'establecimiento', 'costo_estimado' => '50.00']);
    }

    public function test_aceptacion_valida_la_propuesta_completa_y_reutiliza_el_itinerario_en_reintentos(): void
    {
        $ruta = self::RUTA.'/propuestas/aceptar';
        $visita = ['entidad_tipo' => 'atractivo', 'entidad_id' => '11', 'hora_inicio' => '10:00', 'hora_fin' => '11:00', 'costo_estimado' => '1.00'];
        $datos = [
            'propuesta_id' => '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6',
            'nombre' => 'Mi viaje',
            'destino_id' => '7',
            'presupuesto_maximo_aplicado' => '20.00',
            'dias' => [['fecha' => '2026-11-16', 'items' => [$visita, array_replace($visita, ['hora_inicio' => '10:30', 'hora_fin' => '11:30'])]]],
        ];
        Http::fake(fn (Request $request) => str_contains($request->url(), '/destino?')
            ? $this->pagina([$this->destino()])
            : $this->pagina([$this->atractivo('11', '8.00')]));

        $this->enviar('POST', $ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors('dias.0.items.1.hora_inicio');
        $this->assertDatabaseCount('itinerarios', 0);
        $this->assertDatabaseCount('itinerario_dias', 0);
        $this->assertDatabaseCount('itinerario_items', 0);

        $datos['dias'][0]['items'] = [$visita];
        $respuesta = $this->enviar('POST', $ruta, $datos)->assertCreated()
            ->assertJsonPath('data.estado', 'guardado')
            ->assertJsonPath('data.costo_total_estimado', '8.00');
        $this->enviar('POST', $ruta, $datos)->assertOk()->assertJsonPath('data.id', $respuesta->json('data.id'));
        $this->assertDatabaseCount('itinerarios', 1);
        $this->assertDatabaseCount('itinerario_items', 1);

        // Otro turista que conozca el identificador de la propuesta no recibe el itinerario ajeno: obtiene el suyo.
        $otro = $this->enviar('POST', $ruta, $datos, ['sub' => '43'])->assertCreated()->assertJsonPath('data.organizacion_id', '1');
        $this->assertNotSame($respuesta->json('data.id'), $otro->json('data.id'));
        $this->assertDatabaseHas('itinerarios', ['id' => $respuesta->json('data.id'), 'turista_id' => 42]);
    }

    public function test_compone_con_la_preferencia_local_y_catalogo_paginado(): void
    {
        $preferencia = DB::table('preferencias_turista')->insertGetId([
            'turista_id' => 42, 'presupuesto_max' => '30.00', 'hora_inicio_preferida' => '10:00', 'hora_fin_preferida' => '13:00',
        ]);
        DB::table('preferencia_categoria')->insert(['preferencia_id' => $preferencia, 'categoria_id' => 5]);
        Http::fake(fn (Request $request) => match (true) {
            str_contains($request->url(), '/destino?') => $this->pagina([$this->destino()]),
            str_contains($request->url(), 'page=2') => $this->pagina([
                $this->atractivo('12', '15.00', [['id' => '5']]), $this->atractivo('13', '16.00', [['id' => '5']]),
            ], 2, 2),
            default => $this->pagina([$this->atractivo('11', '1.00')], 1, 2),
        });

        $this->enviar('POST', self::RUTA, $this->datos(['presupuesto_total' => null]))
            ->assertCreated()->assertJsonPath('data.preferencia_id', (string) $preferencia)
            ->assertJsonPath('data.organizacion_id', '1')
            ->assertJsonPath('data.presupuesto_total', '30.00')->assertJsonPath('data.costo_total_estimado', '15.00')
            ->assertJsonPath('data.dias_itinerario.0.fecha', '2026-11-16')
            ->assertJsonPath('data.dias_itinerario.1.fecha', '2026-11-17')
            ->assertJsonPath('data.dias_itinerario.0.items.0.entidad_id', '12')
            ->assertJsonPath('data.dias_itinerario.0.items.0.hora_inicio', '10:00');
        Http::assertSentCount(3);
        $this->assertDatabaseCount('itinerario_items', 1);
    }

    public function test_alta_manual_conserva_cero_y_los_fallos_de_catalogo_no_crean_itinerarios(): void
    {
        DB::table('preferencias_turista')->insert(['turista_id' => 42, 'presupuesto_max' => '30.00']);
        Http::fake(['https://catalogo.test/*' => Http::sequence()
            ->push($this->pagina([$this->destino()]))->push($this->pagina([]))
            ->push($this->pagina([$this->destino()]))->pushStatus(503)
            // Caída sostenida: la consulta se reintenta y sigue recibiendo 503.
            ->whenEmpty(Http::response([], 503))]);

        $this->enviar('POST', self::RUTA, $this->datos(['dias' => 61]))
            ->assertUnprocessable()->assertJsonValidationErrors('dias');
        $this->enviar('POST', self::RUTA, $this->datos([
            'presupuesto_total' => 0, 'componer_automaticamente' => false, 'fecha_inicio' => null,
        ]))->assertCreated()->assertJsonPath('data.presupuesto_total', '0.00')
            ->assertJsonPath('data.dias_itinerario.0.fecha', null)->assertJsonPath('data.dias_itinerario.0.items', []);
        $this->enviar('POST', self::RUTA, $this->datos())->assertUnprocessable()->assertJsonValidationErrors('destino_id');
        $this->enviar('POST', self::RUTA, $this->datos())->assertServiceUnavailable();
        $this->assertDatabaseCount('itinerarios', 1);
        $this->assertDatabaseCount('itinerario_dias', 2);
        // La última consulta cae y se intenta 3 veces.
        Http::assertSentCount(6);
    }

    public function test_consultas_respetan_titular_estado_paginacion_y_rol(): void
    {
        foreach (range(1, 12) as $n) {
            $id = DB::table('itinerarios')->insertGetId([
                'turista_id' => 42, 'destino_id' => $n === 12 ? 8 : 7, 'nombre' => 'Plan '.$n,
                'descripcion' => 'Recorrido', 'presupuesto_total' => 10, 'dias' => 1,
                'estado' => $n === 11 ? 'finalizado' : 'activo', 'created_at' => '2026-11-16 10:00:00',
            ]);
            DB::table('itinerario_dias')->insert(['itinerario_id' => $id, 'numero_dia' => 1]);
        }
        $ajeno = DB::table('itinerarios')->insertGetId(['turista_id' => 43, 'destino_id' => 7, 'nombre' => 'Plan ajeno', 'dias' => 1]);

        $this->getJson(self::RUTA)->assertUnauthorized();
        $this->enviar('GET', self::RUTA.'?buscar=recorrido&destino_id=7&page=2')
            ->assertOk()->assertJsonPath('meta.total', 11)->assertJsonCount(2, 'data');
        $this->enviar('GET', self::RUTA.'/agenda?page=2')->assertOk()->assertJsonPath('meta.total', 11)
            ->assertJsonCount(1, 'data')->assertJsonPath('total_programados', 11)
            ->assertJsonPath('presupuesto_referencial', '110.00')->assertJsonPath('resumen_estados.activo', 11);
        $this->enviar('GET', self::RUTA.'/opciones?destino_id=7')->assertOk()
            ->assertJsonCount(10, 'data')->assertJsonPath('data.0.dias_itinerario.0.numero_dia', 1);
        $this->enviar('GET', self::RUTA.'/resumen')->assertOk()
            ->assertJsonPath('data.total_itinerarios', 12)->assertJsonCount(5, 'data.itinerarios_recientes');
        $this->enviar('GET', '/api/admin/itinerarios/resumen')->assertForbidden();
        $this->enviar('GET', '/api/admin/itinerarios/resumen', afirmacion: ['rol' => 'administrador_plataforma'])
            ->assertOk()->assertJsonPath('data.total_itinerarios', 13);
        $this->enviar('GET', '/api/admin/itinerarios/resumen', afirmacion: ['rol' => 'administrador', 'org' => '1'])
            ->assertOk()->assertJsonPath('data.total_itinerarios', 13);
        $this->enviar('GET', '/api/admin/itinerarios/resumen', afirmacion: ['rol' => 'administrador', 'org' => '2'])
            ->assertOk()->assertJsonPath('data.total_itinerarios', 0)->assertJsonCount(0, 'data.itinerarios_recientes');
        // El itinerario de otro turista responde igual que uno inexistente.
        $this->enviar('GET', self::RUTA.'/'.$ajeno)->assertNotFound();
        $this->enviar('DELETE', self::RUTA.'/'.$ajeno)->assertNotFound();
        $this->enviar('GET', self::RUTA.'/9999')->assertNotFound();
        Http::assertNothingSent();
    }

    private function datos(array $cambios = []): array
    {
        return array_replace(['destino_id' => '7', 'nombre' => 'Viaje', 'dias' => 2, 'fecha_inicio' => '2026-11-16'], $cambios);
    }

    private function destino(): array
    {
        return ['id' => '7', 'nombre' => 'Destino', 'estado' => 'activo', 'organizacion_id' => '1'];
    }

    private function atractivo(string $id, string $costo, array $categorias = []): array
    {
        return ['id' => $id, 'nombre' => 'Museo', 'destino_id' => '7', 'estado' => 'activo',
            'costo_entrada' => $costo, 'duracion_estimada_min' => 60, 'categorias' => $categorias];
    }

    private function pagina(array $filas, int $actual = 1, int $ultima = 1): array
    {
        return ['data' => ['current_page' => $actual, 'last_page' => $ultima, 'data' => $filas]];
    }
}
