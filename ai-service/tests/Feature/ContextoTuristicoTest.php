<?php

namespace Tests\Feature;

use App\Auth\IdentidadVerificada;
use App\Http\Middleware\AutenticarIdentidadFirmada;
use App\Modules\GeneracionItinerarios\Services\ContextoTuristicoService;
use App\Modules\GeneracionItinerarios\Services\GeneracionItinerarioService;
use App\Modules\GeneracionItinerarios\Services\InterpretadorIndicaciones;
use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use Illuminate\Http\Client\Request as SolicitudHttp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ContextoTuristicoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['services.contexto_turistico' => ['catalogo_url' => 'https://catalogo.test']]);
        Http::preventStrayRequests();
    }

    public function test_reune_el_contexto_paginado_del_destino_sin_reenviar_credenciales_al_catalogo(): void
    {
        $atractivo = ['id' => '11', 'destino_id' => '4', 'estado' => 'activo', 'costo_entrada' => '20.00'];
        $horarios = ['jueves' => ['abre' => '09:30', 'cierra' => '17:00']];
        $contexto = [
            'preferencias' => ['turista_id' => '42', 'presupuesto_max' => '600.00'],
            'reglas_composicion' => ['separacion_visitas_min' => 30],
        ];
        Http::fake([
            'https://catalogo.test/api/catalogo/destinos/4' => Http::response(['data' => ['id' => '4', 'estado' => 'activo']]),
            'https://catalogo.test/api/catalogo/atractivos?destino_id=4&page=1' => $this->pagina(1, 2, [
                ['id' => '10', 'destino_id' => '8', 'estado' => 'activo'],
            ]),
            'https://catalogo.test/api/catalogo/atractivos?destino_id=4&page=2' => $this->pagina(2, 2, [$atractivo]),
            'https://catalogo.test/api/catalogo/atractivos/11' => Http::response(['data' => $atractivo + ['horarios' => $horarios]]),
            'https://catalogo.test/api/catalogo/actividades?*' => $this->pagina(1, 1, [
                ['id' => 5, 'destino_id' => 4, 'estado' => 'activo', 'costo' => '40.00', 'latitud' => '-12.04', 'horarios_configurados' => true, 'horarios' => $horarios],
            ]),
            'https://catalogo.test/api/catalogo/rutas?*' => $this->pagina(1, 1, [
                ['id' => '9', 'destino_id' => '4', 'estado' => 'activo', 'paradas' => [['atractivo_id' => '11', 'orden' => 1]]],
            ]),
        ]);

        $resultado = app(ContextoTuristicoService::class)->obtener(4, $this->solicitud($contexto));

        $this->assertSame(['usuario_id' => '42', 'organizacion_id' => '7'], $resultado['identidad']);
        $this->assertSame($contexto['preferencias'], $resultado['preferencias']);
        $this->assertSame($contexto['reglas_composicion'], $resultado['reglas_composicion']);
        $this->assertSame([$atractivo + ['horarios' => $horarios]], $resultado['atractivos']);
        $this->assertSame('-12.04', $resultado['actividades'][0]['latitud']);
        $this->assertTrue($resultado['actividades'][0]['horarios_configurados']);
        $this->assertSame($horarios, $resultado['actividades'][0]['horarios']);
        $this->assertSame('11', $resultado['rutas'][0]['paradas'][0]['atractivo_id']);
        Http::assertNotSent(fn (SolicitudHttp $solicitud): bool => str_contains($solicitud->url(), '/establecimientos'));
        Http::assertNotSent(fn (SolicitudHttp $solicitud): bool => ! str_starts_with($solicitud->url(), 'https://catalogo.test/')
            || $solicitud->hasHeader('Authorization') || $solicitud->hasHeader('Cookie'));
    }

    public function test_consulta_el_catalogo_por_http_solo_si_su_host_es_interno_declarado(): void
    {
        config(['services.contexto_turistico.catalogo_url' => 'http://catalogo:8001']);
        $opciones = 'http://catalogo:8001/api/catalogo/atractivos/opciones';
        Http::fake([$opciones => Http::response(['data' => ['categorias' => []]])]);

        try {
            app(ContextoTuristicoService::class)->opcionesCatalogo();
            $this->fail('Se esperaba un origen no permitido.');
        } catch (HttpException $error) {
            $this->assertSame(503, $error->getStatusCode());
        }
        Http::assertNothingSent();

        config(['services.http_internos' => ['catalogo']]);
        $this->assertSame(['categorias' => []], app(ContextoTuristicoService::class)->opcionesCatalogo());
        Http::assertSent(fn (SolicitudHttp $solicitud): bool => $solicitud->url() === $opciones);
    }

    public function test_envia_la_clave_del_gateway_solo_por_https(): void
    {
        config(['services.contexto_turistico.clave_gateway' => 'clave-compartida-con-el-gateway']);
        Http::fake(['*/api/catalogo/atractivos/opciones' => Http::response(['data' => ['categorias' => []]])]);

        app(ContextoTuristicoService::class)->opcionesCatalogo();
        config(['services.contexto_turistico.catalogo_url' => 'http://catalogo:8001', 'services.http_internos' => ['catalogo']]);
        app(ContextoTuristicoService::class)->opcionesCatalogo();

        Http::assertSent(fn (SolicitudHttp $solicitud): bool => str_starts_with($solicitud->url(), 'https://catalogo.test/')
            && $solicitud->hasHeader(ContextoTuristicoService::CABECERA_GATEWAY, 'clave-compartida-con-el-gateway'));
        Http::assertSent(fn (SolicitudHttp $solicitud): bool => str_starts_with($solicitud->url(), 'http://catalogo:8001/')
            && ! $solicitud->hasHeader(ContextoTuristicoService::CABECERA_GATEWAY));
    }

    public function test_las_opciones_de_una_empresa_solo_incluyen_sus_destinos(): void
    {
        config(['services.contexto_turistico.catalogo_url' => 'http://catalogo:8001', 'services.http_internos' => ['catalogo']]);
        $opciones = 'http://catalogo:8001/api/catalogo/atractivos/opciones?organizacion_id=2';
        Http::fake(['http://catalogo:8001/api/catalogo/atractivos/opciones*' => Http::response(['data' => ['destinos' => [], 'categorias' => []]])]);

        app(ContextoTuristicoService::class)->opcionesCatalogo('2');

        Http::assertSent(fn (SolicitudHttp $solicitud): bool => $solicitud->url() === $opciones);
    }

    public function test_rechaza_un_contexto_ausente_o_de_otro_turista_sin_consultar_el_catalogo(): void
    {
        Http::fake();
        $ajeno = array_replace($this->contextoTurista(), ['preferencias' => ['turista_id' => '43']]);

        foreach ([$this->solicitud($ajeno), $this->solicitud(null)] as $solicitud) {
            try {
                app(ContextoTuristicoService::class)->obtener(4, $solicitud);
                $this->fail('Se esperaba un contexto no disponible.');
            } catch (HttpException $error) {
                $this->assertSame(503, $error->getStatusCode());
            }
        }

        Http::assertNothingSent();
    }

    public function test_registra_entrada_estados_y_resultado_con_el_motor_determinista(): void
    {
        $datos = ['destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10', 'categorias_interes' => [2]];
        Http::fake([
            'https://catalogo.test/api/catalogo/atractivos/opciones' => Http::response(['data' => ['categorias' => [['id' => '2']]]]),
            'https://catalogo.test/api/catalogo/destinos/4?organizacion_id=7' => Http::response(['data' => ['id' => '4', 'estado' => 'activo']]),
            'https://catalogo.test/*' => $this->pagina(1, 1, []),
        ]);

        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('crear')->once()->ordered()->with(Mockery::on(fn (array $documento): bool => $documento['entrada'] === $datos && $documento['usuario_id'] === 42 && $documento['organizacion_id'] === 7
            && $documento['tipo'] === 'generacion_itinerario' && $documento['estado'] === 'pendiente'
            && $documento['motor'] === 'determinista' && str_ends_with($documento['created_at'], '+00:00')
            && $documento['created_at'] === $documento['updated_at']))->andReturn('solicitud-1');
        $repositorio->shouldReceive('obtener')->twice()->with('solicitud-1')->andReturn(['usuario_id' => 42]);
        $repositorio->shouldReceive('actualizar')->once()->ordered()->with('solicitud-1', Mockery::on(
            fn (array $cambios): bool => $cambios['estado'] === 'procesando'
        ));
        $guardado = null;
        $repositorio->shouldReceive('actualizar')->once()->ordered()->with('solicitud-1', Mockery::on(
            fn (array $cambios): bool => $cambios['estado'] === 'completada' && $cambios['motor'] === 'determinista'
        ))->andReturnUsing(function (string $id, array $cambios) use (&$guardado): void {
            $guardado = $cambios['resultado'];
        });

        $respuesta = $this->enviarFirmado('POST', '/api/ia/itinerarios/generar', $datos + ['contexto' => $this->contextoTurista()])
            ->assertCreated()->json();

        $this->assertSame('solicitud-1', $respuesta['solicitud_id']);
        $this->assertSame('determinista', $respuesta['motor']);
        $this->assertSame('completada', $respuesta['estado']);
        $this->assertSame('sin_propuesta', $respuesta['resultado']['estado_propuesta']);
        $this->assertSame(0, $respuesta['resultado']['puntuacion']);
        $this->assertSame($guardado, $respuesta['resultado']);
    }

    public function test_el_turista_sin_empresa_planifica_con_el_catalogo_del_portal_indicado(): void
    {
        $datos = ['destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10', 'organizacion_id' => 5];
        Http::fake([
            'https://catalogo.test/api/catalogo/destinos/4?organizacion_id=5' => Http::response(['data' => ['id' => '4', 'estado' => 'activo']]),
            'https://catalogo.test/*' => $this->pagina(1, 1, []),
        ]);
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('crear')->once()->with(Mockery::on(fn (array $documento): bool => $documento['organizacion_id'] === 5))->andReturn('solicitud-1');
        $repositorio->shouldReceive('obtener')->andReturn(['usuario_id' => 42]);
        $repositorio->shouldReceive('actualizar');

        $this->enviarFirmado('POST', '/api/ia/itinerarios/generar', $datos + ['contexto' => $this->contextoTurista()], ['org' => null])
            ->assertCreated()->assertJsonPath('estado', 'completada');
        Http::assertSent(fn ($peticion): bool => $peticion->url() === 'https://catalogo.test/api/catalogo/destinos/4?organizacion_id=5');
    }

    public function test_la_empresa_de_la_identidad_prevalece_y_un_portal_invalido_se_rechaza(): void
    {
        $datos = ['destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10'];
        Http::fake([
            'https://catalogo.test/api/catalogo/destinos/4?organizacion_id=7' => Http::response(['data' => ['id' => '4', 'estado' => 'activo']]),
            'https://catalogo.test/*' => $this->pagina(1, 1, []),
        ]);
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('crear')->once()->with(Mockery::on(fn (array $documento): bool => $documento['organizacion_id'] === 7))->andReturn('solicitud-1');
        $repositorio->shouldReceive('obtener')->andReturn(['usuario_id' => 42]);
        $repositorio->shouldReceive('actualizar');
        $ruta = '/api/ia/itinerarios/generar';

        $this->enviarFirmado('POST', $ruta, $datos + ['organizacion_id' => 5, 'contexto' => $this->contextoTurista()])->assertCreated();
        foreach (['5', 0, 'abc'] as $invalido) {
            $this->enviarFirmado('POST', $ruta, $datos + ['organizacion_id' => $invalido, 'contexto' => $this->contextoTurista()])
                ->assertJsonValidationErrors('organizacion_id');
        }
        Http::assertNotSent(fn ($peticion): bool => str_contains($peticion->url(), 'organizacion_id=5'));
    }

    public function test_rechaza_categorias_inexistentes_y_distingue_un_fallo_de_catalogo(): void
    {
        Http::fake([
            'https://catalogo.test/api/catalogo/atractivos/opciones' => Http::sequence()
                ->push(['data' => ['categorias' => [['id' => '2']]]])
                ->pushStatus(503)
                // Caída sostenida: la consulta se reintenta y sigue recibiendo 503.
                ->whenEmpty(Http::response([], 503)),
        ]);
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('crear')->twice()->andReturn('solicitud-1');
        $repositorio->shouldReceive('obtener')->times(4)->with('solicitud-1')->andReturn(['usuario_id' => 42]);
        $repositorio->shouldReceive('actualizar')->times(4);
        $datos = ['destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10', 'categorias_interes' => [9, 2, 10]];
        $ruta = '/api/ia/itinerarios/generar';
        $datos['contexto'] = $this->contextoTurista();

        $this->enviarFirmado('POST', $ruta, $datos)->assertUnprocessable()
            ->assertJsonValidationErrors(['categorias_interes.0', 'categorias_interes.2'])
            ->assertJsonMissingValidationErrors(['categorias_interes.1']);
        $this->enviarFirmado('POST', $ruta, $datos)->assertServiceUnavailable();
    }

    public function test_la_propuesta_es_privada_y_solo_se_expone_si_esta_completada(): void
    {
        $id = '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6';
        $documento = [
            'usuario_id' => 42, 'organizacion_id' => 7, 'tipo' => 'generacion_itinerario',
            'estado' => 'completada', 'resultado' => ['destino_id' => '4'],
        ];
        $this->mock(SolicitudIARepository::class)->shouldReceive('obtener')->with($id)->times(4)->andReturn(
            array_replace($documento, ['usuario_id' => 43]),
            array_replace($documento, ['organizacion_id' => 8]),
            array_replace($documento, ['estado' => 'procesando']),
            $documento,
        );
        $ruta = '/api/ia/itinerarios/propuestas/'.$id;

        $this->enviarFirmado('GET', $ruta)->assertNotFound();
        $this->enviarFirmado('GET', $ruta)->assertNotFound();
        $this->enviarFirmado('GET', $ruta)->assertNotFound();
        $this->enviarFirmado('GET', $ruta)->assertOk()->assertJsonPath('data.destino_id', '4');
    }

    public function test_la_propuesta_de_otro_turista_o_de_otra_empresa_responde_igual_que_una_inexistente(): void
    {
        config(['app.debug' => false]);
        $id = '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6';
        $documento = [
            'usuario_id' => 42, 'organizacion_id' => 7, 'tipo' => 'generacion_itinerario',
            'estado' => 'completada', 'resultado' => ['destino_id' => '4', 'dias' => []],
        ];
        $this->mock(SolicitudIARepository::class)->shouldReceive('obtener')->with($id)->times(6)->andReturn(
            null, array_replace($documento, ['usuario_id' => 43]), array_replace($documento, ['organizacion_id' => 8]),
            null, array_replace($documento, ['usuario_id' => 43]), array_replace($documento, ['organizacion_id' => 8]),
        );

        foreach (['/api/ia/itinerarios/propuestas/'.$id, '/api/ia/itinerarios/propuestas/'.$id.'/establecimientos'] as $ruta) {
            $inexistente = $this->enviarFirmado('GET', $ruta)->assertNotFound();
            foreach (['de otro turista', 'de otra empresa'] as $caso) {
                $ajena = $this->enviarFirmado('GET', $ruta);
                $this->assertSame([$inexistente->getStatusCode(), $inexistente->json()], [$ajena->getStatusCode(), $ajena->json()], $caso);
            }
        }
        Http::assertNothingSent();
    }

    public function test_consulta_establecimientos_opcionales_solo_para_la_propuesta_propia_seleccionada(): void
    {
        $id = '8c4fbea3-41dd-4489-bb90-8bcd84c5a9d6';
        $establecimiento = ['id' => '12', 'destino_id' => '4', 'estado' => 'activo', 'rango_precio' => '$$'];
        $catalogo = 'https://catalogo.test/api/catalogo/establecimientos';
        Http::fake([
            $catalogo.'?destino_id=4&page=1' => $this->pagina(1, 1, [
                $establecimiento, ['id' => '13', 'destino_id' => '5', 'estado' => 'activo'],
            ]),
            $catalogo.'/12' => Http::response(['data' => $establecimiento]),
        ]);
        $documento = [
            'usuario_id' => 42, 'organizacion_id' => 7, 'tipo' => 'generacion_itinerario',
            'estado' => 'completada', 'resultado' => ['destino_id' => '4', 'dias' => []],
        ];
        $this->mock(SolicitudIARepository::class)->shouldReceive('obtener')->with($id)->twice()->andReturn(
            array_replace($documento, ['usuario_id' => 43]),
            $documento,
        );
        $ruta = '/api/ia/itinerarios/propuestas/'.$id.'/establecimientos';

        $this->enviarFirmado('GET', $ruta)->assertNotFound();
        Http::assertNotSent(fn (SolicitudHttp $solicitud): bool => str_contains($solicitud->url(), '/establecimientos'));

        $this->enviarFirmado('GET', $ruta.'?destino_id=5')->assertOk()
            ->assertJsonPath('data.solicitud_id', $id)
            ->assertJsonPath('data.destino_id', '4')
            ->assertJsonPath('data.incluidos_en_presupuesto', false)
            ->assertJsonPath('data.establecimientos.0.rango_precio', '$$')
            ->assertJsonCount(1, 'data.establecimientos');
    }

    public function test_registra_el_fallo_de_catalogo_y_conserva_el_error_original(): void
    {
        Http::fake([
            'https://catalogo.test/*' => Http::response([], 503),
        ]);
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('crear')->once()->ordered()->andReturn('solicitud-1');
        $repositorio->shouldReceive('obtener')->twice()->with('solicitud-1')->andReturn(['usuario_id' => 42]);
        foreach (['procesando', 'fallida'] as $estado) {
            $repositorio->shouldReceive('actualizar')->once()->ordered()->with('solicitud-1', Mockery::on(
                fn (array $cambios): bool => $cambios['estado'] === $estado
            ));
        }

        try {
            app(GeneracionItinerarioService::class)->generar([
                'destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10',
            ], $this->solicitud(), app(InterpretadorIndicaciones::class));
            $this->fail('Se esperaba un error de catálogo.');
        } catch (HttpException $error) {
            $this->assertSame(503, $error->getStatusCode());
        }
    }

    private function contextoTurista(): array
    {
        return [
            'preferencias' => null,
            'reglas_composicion' => [
                'jornada_predeterminada' => ['inicio' => '09:00', 'fin' => '18:00'],
                'duracion_predeterminada_min' => 90,
                'separacion_visitas_min' => 30,
            ],
        ];
    }

    /** Simula una petición que ya pasó por el middleware de identidad firmada. */
    private function solicitud(?array $contexto = []): Request
    {
        $cuerpo = $contexto === null ? [] : ['contexto' => $contexto === [] ? $this->contextoTurista() : $contexto];
        $solicitud = Request::create('/api/ia/itinerarios/generar', 'POST', server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode((object) $cuerpo, JSON_THROW_ON_ERROR));
        $solicitud->attributes->set(AutenticarIdentidadFirmada::ATRIBUTO_IDENTIDAD, new IdentidadVerificada('42', 'turista', 'activo', '7'));

        return $solicitud;
    }

    private function pagina(int $actual, int $ultima, array $filas): array
    {
        return ['data' => ['current_page' => $actual, 'last_page' => $ultima, 'data' => $filas]];
    }
}
