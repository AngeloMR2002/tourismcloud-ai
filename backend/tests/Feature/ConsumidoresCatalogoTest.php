<?php

namespace Tests\Feature;

use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Itinerarios\Services\ItinerarioItemService;
use App\Modules\Preferencias\Services\PreferenciaService;
use App\Modules\Usuarios\Models\Usuario;
use App\Services\RecursoCatalogo;
use Firebase\JWT\JWT;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Psr\Log\NullLogger;
use Tests\TestCase;

/** PostgreSQL real en un esquema desechable, archivos falsos y registro de JWT simulado. */
#[AllowMockObjectsWithoutExpectations]
class ConsumidoresCatalogoTest extends TestCase
{
    private ?string $esquema = null;

    private string $secreto;

    private array $consumidas = [];

    public function createApplication()
    {
        $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->beforeBootstrapping(LoadEnvironmentVariables::class, static fn ($app) => $app->useEnvironmentPath(__DIR__.'/__sin_archivos_de_entorno__'));
        $app->instance('log', new NullLogger);
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $config = getenv('CONSUMIDORES_TEST_DB');
        if (! is_string($config) || $config === '') {
            $this->markTestSkipped('Define CONSUMIDORES_TEST_DB con una conexión PostgreSQL de pruebas para ejecutar esta suite.');
        }
        $this->esquema = 'consumidores_test_'.bin2hex(random_bytes(8));
        $this->secreto = bin2hex(random_bytes(48));
        config()->set([
            'app.debug' => false, 'database.default' => 'pgsql',
            'database.connections.pgsql' => array_replace(json_decode($config, true, 32, JSON_THROW_ON_ERROR), ['driver' => 'pgsql', 'search_path' => $this->esquema]),
            'identidad_firmada.secreto' => $this->secreto,
            'cache.stores.afirmaciones' => ['driver' => 'database', 'connection' => 'pgsql_afirmaciones', 'table' => 'identidad_afirmaciones_cache'],
        ]);
        DB::purge('pgsql');
        DB::statement('CREATE SCHEMA "'.$this->esquema.'"');
        DB::statement('SET search_path TO "'.$this->esquema.'"');

        foreach (['0001_01_01_000001_create_organizaciones_table.php', '0001_01_01_000002_create_usuarios_table.php',
            '0001_01_01_000003_create_destinos_table.php', '0001_01_01_000004_create_categorias_interes_table.php',
            '0001_01_01_000016_create_preferencias_turista_table.php', '0001_01_01_000017_create_preferencia_categoria_table.php',
            '0001_01_01_000018_create_itinerarios_table.php', '0001_01_01_000019_create_itinerario_dias_table.php', '0001_01_01_000020_create_itinerario_items_table.php',
            '2026_10_22_010657_create_favoritos_table.php', '2026_11_18_232214_detach_catalogo_references_from_consumers.php'] as $archivo) {
            (require database_path('migrations/'.$archivo))->up();
        }
        DB::statement('DROP TABLE destinos, categorias_interes');
        config()->set(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32)), 'catalogo.url' => 'https://catalogo.test', 'catalogo.identidad.secreto' => $this->secreto, 'session.driver' => 'array']);
        $this->withoutVite();
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        if ($this->esquema !== null && preg_match('/\Aconsumidores_test_[a-f0-9]{16}\z/D', $this->esquema) === 1) {
            DB::statement('DROP SCHEMA IF EXISTS "'.$this->esquema.'" CASCADE');
            DB::purge('pgsql');
        }
        parent::tearDown();
    }

    private function usuario(): Usuario
    {
        DB::table('usuarios')->insert(['id' => 42, 'nombre' => 'Ana', 'apellido' => 'Turista', 'email' => 'ana@example.test', 'rol' => 'turista', 'estado' => 'activo']);

        return Usuario::findOrFail(42);
    }

    private function simular(): void
    {
        Http::fake(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $filtros);
            $tipo = basename(parse_url($request->url(), PHP_URL_PATH));
            $datos = match ($tipo) {
                'destino', 'destinos' => [['id' => '91', 'nombre' => 'Cusco', 'estado' => 'activo']],
                'categoria' => [['id' => '33', 'nombre' => 'Cultura remota']],
                'atractivo' => [['id' => '901', 'destino_id' => '91', 'nombre' => 'Museo remoto', 'estado' => 'activo', 'costo_entrada' => '10.00', 'duracion_estimada_min' => 60,
                    'destino' => ['id' => '91', 'nombre' => 'Cusco', 'estado' => 'activo'], 'categorias' => [['id' => '33', 'nombre' => 'Cultura remota']],
                    'horarios' => ['lunes' => ['abre' => '09:00', 'cierra' => '18:00']], 'portada_url' => 'https://catalogo.test/storage/atractivos/portadas/museo.png', 'total_resenas' => 1, 'promedio_puntuacion' => 5]],
                'actividad' => [['id' => '902', 'destino_id' => '91', 'nombre' => 'Paseo remoto', 'estado' => 'activo', 'costo' => '5.00', 'duracion_estimada_min' => 60,
                    'destino' => ['id' => '91', 'nombre' => 'Cusco', 'estado' => 'activo'], 'categorias' => [['id' => '33', 'nombre' => 'Cultura remota']]]],
                'establecimiento' => [['id' => '903', 'destino_id' => '91', 'nombre' => 'Hotel remoto', 'estado' => 'activo', 'tipo' => 'hotel', 'rango_precio' => 'Medio',
                    'destino' => ['id' => '91', 'nombre' => 'Cusco', 'estado' => 'activo'], 'categorias' => []]],
                'ruta' => [['id' => '904', 'destino_id' => '91', 'nombre' => 'Ruta remota', 'estado' => 'activo', 'destino' => ['id' => '91', 'nombre' => 'Cusco', 'estado' => 'activo'], 'paradas_count' => 2, 'costo_entradas_referencial' => '10.00']],
                'actividades' => [],
                default => throw new \LogicException('Petición inesperada: '.$tipo),
            };
            if (isset($filtros['ids'])) {
                $datos = array_values(array_filter($datos, fn ($fila) => in_array($fila['id'], $filtros['ids'])));
            }

            return Http::response(['data' => ['data' => $datos, 'current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => count($datos)]]);
        });
    }

    public function test_inicio_usa_destinos_remotos_sin_tablas_catalogo(): void
    {
        $this->simular();
        $this->get('/')->assertOk()->assertSee('Cusco');
    }

    public function test_preferencias_guardan_ids_remotos_y_recomendaciones_usan_catalogo(): void
    {
        $this->actingAs($this->usuario());
        $this->simular();
        request()->setUserResolver(fn () => auth()->user());
        $preferencias = app(PreferenciaService::class);
        $preferencia = $preferencias->crear(['turista_id' => 42, 'presupuesto_max' => 100, 'dias_disponibles' => 2, 'categorias' => [33]]);
        self::assertSame('Cultura remota', $preferencia->categorias->first()->nombre);
        self::assertSame(33, DB::table('preferencia_categoria')->value('categoria_id'));
        $this->get('/recomendaciones')->assertOk()->assertSee('Museo remoto')->assertSee('Paseo remoto');
        $this->get('/turista/42/preferencias')->assertOk()->assertSee('Cultura remota');
    }

    public function test_itinerario_con_destino_solo_remoto_compone_visitas_y_se_muestra_en_agenda_dashboard(): void
    {
        $this->actingAs($this->usuario());
        $this->simular();
        $this->post('/itinerarios', ['destino_id' => '91', 'nombre' => 'Viaje remoto', 'dias' => 2, 'presupuesto_total' => 100])->assertRedirect(route('itinerarios.index'))->assertSessionHasNoErrors();
        $id = DB::table('itinerarios')->value('id');
        self::assertSame(91, DB::table('itinerarios')->value('destino_id'));
        self::assertSame(901, DB::table('itinerario_items')->value('entidad_id'));
        $this->get('/itinerarios')->assertOk()->assertSee('Cusco');
        $this->get('/itinerarios/'.$id)->assertOk()->assertSee('Museo remoto');
        $this->get('/agenda')->assertOk()->assertSee('Viaje remoto');
        $this->get('/dashboard')->assertOk()->assertSee('Cusco');
        $this->get('/itinerarios/crear?destino_id=91')->assertOk()->assertSee('Cusco');
    }

    public function test_favoritos_guardan_referencias_remotas_filtran_y_muestran_portada_remota(): void
    {
        $this->actingAs($this->usuario());
        $this->simular();
        foreach (['atractivo' => 901, 'actividad' => 902, 'establecimiento' => 903, 'ruta' => 904] as $tipo => $id) {
            $this->post(route('favoritos.store', [$tipo, $id]))->assertRedirect(route('favoritos.index'));
        }
        self::assertSame(4, DB::table('favoritos')->count());
        $this->get(route('favoritos.index'))->assertOk()->assertSee('Museo remoto')->assertSee('Ruta remota')->assertSee('https://catalogo.test/storage/atractivos/portadas/museo.png', false);
        $this->get(route('favoritos.index', ['tipo' => 'actividad']))->assertOk()->assertSee('Paseo remoto')->assertDontSee('Museo remoto');
        $this->delete(route('favoritos.destroy', ['atractivo', 901]))->assertRedirect();
        self::assertSame(3, DB::table('favoritos')->count());
    }

    public function test_fallo_remoto_no_recurre_a_tablas_locales(): void
    {
        $this->actingAs($this->usuario());
        Http::fake(['https://catalogo.test/*' => Http::response([], 503)]);
        $this->get('/dashboard')->assertStatus(503);
    }

    public function test_edicion_de_visitas_respeta_horarios_y_presupuesto_con_entidades_remotas(): void
    {
        $this->actingAs($this->usuario());
        $this->simular();
        $this->post('/itinerarios', ['destino_id' => 91, 'nombre' => 'Manual', 'dias' => 1, 'presupuesto_total' => 20, 'fecha_inicio' => '2026-11-23', 'componer_automaticamente' => false])->assertSessionHasNoErrors();
        $id = DB::table('itinerarios')->value('id');
        $dia = DB::table('itinerario_dias')->value('id');
        $datos = ['itinerario_dia_id' => $dia, 'entidad_tipo' => 'atractivo', 'entidad_id' => 901, 'hora_inicio' => '08:00', 'hora_fin' => '09:00'];
        $this->post('/itinerarios/'.$id.'/items', $datos)->assertSessionHasErrors('hora_inicio');
        $this->post('/itinerarios/'.$id.'/items', array_replace($datos, ['hora_inicio' => '09:00', 'hora_fin' => '10:00']))->assertSessionHasNoErrors();
        self::assertSame('10.00', DB::table('itinerario_items')->value('costo_estimado'));
        $item = DB::table('itinerario_items')->value('id');
        $this->put('/itinerarios/'.$id.'/items/'.$item, ['itinerario_dia_id' => $dia, 'hora_inicio' => '10:00', 'hora_fin' => '11:00'])->assertSessionHasNoErrors();
        self::assertSame('10:00:00', DB::table('itinerario_items')->value('hora_inicio'));
    }

    public function test_categoria_remota_inexistente_no_se_guarda(): void
    {
        $this->actingAs($this->usuario());
        request()->setUserResolver(fn () => auth()->user());
        $this->simular();
        $this->expectException(ValidationException::class);
        app(PreferenciaService::class)->crear(['turista_id' => 42, 'presupuesto_max' => 100, 'dias_disponibles' => 2, 'categorias' => [999]]);
    }

    public function test_visitas_a_actividades_respetan_dias_y_horas_publicados(): void
    {
        $this->actingAs($this->usuario());
        $this->simular();
        $this->post('/itinerarios', ['destino_id' => 91, 'nombre' => 'Actividad con horario', 'dias' => 1, 'presupuesto_total' => 20, 'fecha_inicio' => '2026-11-23', 'componer_automaticamente' => false])->assertSessionHasNoErrors();
        $itinerario = Itinerario::firstOrFail();
        $dia = $itinerario->diasItinerario->first();
        $entidad = new RecursoCatalogo(['tipo_catalogo' => 'actividad', 'horarios_configurados' => true, 'horarios' => ['lunes' => ['abre' => '10:00', 'cierra' => '12:00']]]);
        $servicio = app(ItinerarioItemService::class);
        self::assertNull($servicio->errorDeHorario($entidad, $dia, '10:00', '11:00'));
        self::assertNotNull($servicio->errorDeHorario($entidad, $dia, '09:00', '10:00'));
        $dia->fecha = '2026-11-24';
        self::assertNotNull($servicio->errorDeHorario($entidad, $dia, '10:00', '11:00'));
        $entidad->horarios = [];
        self::assertNotNull($servicio->errorDeHorario($entidad, $dia, '10:00', '11:00'));
    }

    public function test_formulario_de_actividad_envia_horarios_en_el_json_firmado(): void
    {
        $usuario = $this->usuario();
        $usuario->rol = 'operador_turistico';
        $this->actingAs($usuario);
        Http::fake(['https://catalogo.test/api/operador/actividades' => Http::response(['data' => ['id' => '902', 'nombre' => 'Paseo']], 201)]);
        $horarios = ['lunes' => ['abre' => '10:00', 'cierra' => '12:00']];
        $this->post('/operador/actividades', ['destino_id' => 91, 'nombre' => 'Paseo', 'costo' => '5.00', 'estado' => 'activo', 'horarios' => $horarios])
            ->assertRedirect(route('operador.actividades.index'))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => json_decode($request->body(), true)['horarios'] === $horarios);
        $this->post('/operador/actividades', ['destino_id' => 91, 'nombre' => 'Cerrada', 'costo' => '5.00', 'estado' => 'activo', 'horarios' => [], 'confirmar_horarios' => '1'])
            ->assertRedirect(route('operador.actividades.index'))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => str_contains($request->body(), '"horarios":{}'));
    }

    public function test_editar_solo_el_nombre_con_dias_vacios_no_publica_un_cierre_total(): void
    {
        $usuario = $this->usuario();
        $usuario->rol = 'operador_turistico';
        $this->actingAs($usuario);
        Http::fake(['https://catalogo.test/api/operador/actividades/902' => Http::response(['data' => ['id' => '902', 'nombre' => 'Editada', 'horarios_configurados' => false]], 200)]);
        $horarios = array_fill_keys(['lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado', 'domingo'], ['abre' => '', 'cierra' => '']);
        $this->put('/operador/actividades/902', ['destino_id' => 91, 'nombre' => 'Editada', 'costo' => '5.00', 'estado' => 'activo', 'horarios' => $horarios, 'confirmar_horarios' => '0'])
            ->assertRedirect(route('operador.actividades.index'))->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && ! array_key_exists('horarios', json_decode($request->body(), true))
            && ! array_key_exists('confirmar_horarios', json_decode($request->body(), true)));
    }
}
