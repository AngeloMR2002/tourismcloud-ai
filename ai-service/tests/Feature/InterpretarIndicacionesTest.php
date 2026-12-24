<?php

namespace Tests\Feature;

use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InterpretarIndicacionesTest extends TestCase
{
    private const RUTA = '/api/ia/itinerarios/generar';

    /** Contexto que el backend obtiene de itinerary-service y envía firmado. */
    private const CONTEXTO = [
        'preferencias' => ['turista_id' => '42', 'dias_disponibles' => 2, 'presupuesto_max' => '450.00',
            'hora_inicio_preferida' => '11:00', 'hora_fin_preferida' => '17:00'],
        'reglas_composicion' => [
            'jornada_predeterminada' => ['inicio' => '09:00', 'fin' => '18:00'],
            'duracion_predeterminada_min' => 90, 'separacion_visitas_min' => 30,
        ],
    ];

    private const GEMINI = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-test:generateContent';

    private const OPENAI = 'https://api.openai.com/v1/responses';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.contexto_turistico.catalogo_url' => 'https://catalogo.test',
            'ia.proveedor' => 'gemini', 'ia.respaldo' => null,
            'ia.gemini' => ['clave' => 'prueba', 'modelo' => 'gemini-test'],
        ]);
        Http::preventStrayRequests();
    }

    public function test_resuelve_destino_y_aplica_el_presupuesto_y_jornada_indicados_en_el_texto(): void
    {
        config([
            'ia.proveedor' => 'openai',
            'ia.gemini.modelo' => 'gemini-entorno',
            'ia.gemini.modelos_autorizados' => 'gemini-entorno,gemini-test',
        ]);
        $datos = ['indicaciones' => 'Tres días en Huaraz, hasta S/ 600, solo por la tarde. Naturaleza y aventura suave. prueba@example.test token=privado',
            'fecha_inicio' => '2026-12-10'];
        $entrada = array_replace($datos, ['indicaciones' => 'Tres días en Huaraz, hasta S/ 600, solo por la tarde. Naturaleza y aventura suave. [dato omitido] [dato omitido]']);
        $this->simular([
            'destino' => 'HUARAZ', 'dias' => 3, 'presupuesto_maximo' => '600', 'jornada_preferida' => 'tarde', 'max_visitas_por_dia' => 2, 'intereses' => ['naturaleza', 'aventura'],
            'preferencias' => ['actividades poco exigentes'], 'resumen' => 'Viaje de prueba@example.test',
        ], conVisita: true, explicacion: ['explicacion' => 'La Laguna está programada durante su horario de atención.']);
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('obtenerConfiguracionLLM')->twice()->andReturn([
            'proveedor' => 'gemini',
            'respaldo' => null,
            'modelos' => ['gemini' => 'gemini-test', 'openai' => null],
        ]);
        $repositorio->shouldReceive('crear')->once()->withArgs(fn (array $documento): bool => $documento['entrada'] == $entrada)->andReturn('solicitud-1');
        $repositorio->shouldReceive('obtener')->twice()->with('solicitud-1')->andReturn(['usuario_id' => 42]);
        $repositorio->shouldReceive('actualizar')->once()->with('solicitud-1', Mockery::on(fn (array $cambios): bool => $cambios['estado'] === 'procesando'));
        $repositorio->shouldReceive('actualizar')->once()->with('solicitud-1', Mockery::on(fn (array $cambios): bool => $cambios['estado'] === 'completada' && $cambios['resultado']['interpretacion']['resumen'] === 'Viaje de [dato omitido]'
            && $cambios['historial']['intentos_llm'][0]['proveedor'] === 'gemini'
            && $cambios['historial']['intentos_llm'][0]['modelo'] === 'gemini-test'
            && $cambios['historial']['estado_validacion'] === 'validada'
            && $cambios['historial']['restricciones_interpretadas']['categorias_interes'] === [2, 5]
            && $cambios['historial']['restricciones_interpretadas']['presupuesto_maximo'] === '600'
            && $cambios['historial']['restricciones_interpretadas']['jornada_preferida'] === 'tarde'
            && $cambios['historial']['restricciones_interpretadas']['max_visitas_por_dia'] === 2
            // Cada llamada guarda los tokens que informa Gemini (interpretación y explicación) y el total de la generación.
            && $cambios['historial']['intentos_llm'][0]['tokens'] === ['entrada' => 1200, 'salida' => 150, 'razonamiento' => 800]
            && $cambios['historial']['tokens_llm'] === ['entrada' => 2400, 'salida' => 300, 'razonamiento' => 1600, 'llamadas_con_consumo' => 2]));

        $this->generarFirmado($datos)->assertCreated()
            ->assertJsonPath('motor', 'determinista')
            ->assertJsonPath('resultado.destino_id', '4')
            ->assertJsonPath('resultado.dias.2.fecha', '2026-12-12')
            ->assertJsonPath('resultado.presupuesto_maximo_aplicado', '600.00')
            ->assertJsonPath('resultado.dias.0.items.0.hora_inicio', '13:00')
            ->assertJsonPath('resultado.dias.0.items.0.entidad_id', '11')
            ->assertJsonPath('resultado.explicacion_propuesta.proveedor', 'gemini')
            ->assertJsonPath('resultado.interpretacion.proveedor', 'gemini')
            ->assertJsonPath('resultado.interpretacion.preferencias.0', 'actividades poco exigentes');
        Http::assertSent(function (Request $request) use ($entrada): bool {
            if ($request->url() !== self::GEMINI) {
                return false;
            }

            $contexto = json_decode($request['contents'][0]['parts'][0]['text'], true);

            // El correo y el token no salen hacia el proveedor: viajan ya ocultos, igual que se guardan.
            return $contexto['indicaciones'] === $entrada['indicaciones']
                && ($contexto['catalogo']['destinos'] ?? null) === ['Huaraz']
                && $contexto['catalogo']['categorias'] === ['Naturaleza', 'Aventura']
                && $contexto['preferencias_guardadas']['presupuesto_max'] === '450.00'
                && ! isset($contexto['identidad'], $contexto['preferencias_guardadas']['turista_id'])
                && ! $request->hasHeader('Cookie');
        });
    }

    public function test_pide_la_fecha_si_el_texto_no_la_especifica(): void
    {
        $this->simular(['destino' => 'Huaraz', 'dias' => 3]);
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('obtenerConfiguracionLLM')->once()->andReturnNull();
        $repositorio->shouldReceive('crear')->once()->andReturn('solicitud-1');
        $repositorio->shouldReceive('obtener')->twice()->with('solicitud-1')->andReturn(['usuario_id' => 42]);
        $repositorio->shouldReceive('actualizar')->once()->with('solicitud-1', Mockery::on(fn (array $datos): bool => $datos['estado'] === 'procesando'));
        $repositorio->shouldReceive('actualizar')->once()->with('solicitud-1', Mockery::on(fn (array $datos): bool => $datos['estado'] === 'fallida' && $datos['historial']['estado_validacion'] === 'no_ejecutada'
            && in_array('fecha_inicio', $datos['historial']['errores'][0]['campos'], true)
            && $datos['historial']['intentos_llm'][0]['modelo'] === 'gemini-test'));

        // El mensaje explica que las fechas del texto deben incluir el año (o elegirse en el formulario).
        $this->generarFirmado(['indicaciones' => 'Quiero tres días en Huaraz.'])
            ->assertUnprocessable()->assertJsonMissingValidationErrors('destino_id')
            ->assertJsonValidationErrors(['fecha_inicio' => 'Indica la fecha de inicio con el año (por ejemplo, «24 de diciembre de 2026») o elígela en el formulario.']);
    }

    public function test_aplica_el_presupuesto_la_jornada_y_la_duracion_guardados_si_el_texto_no_los_fija(): void
    {
        // Un máximo fuera de rango se descarta en lugar de rechazar la solicitud.
        $this->simular(['preferencias' => ['presupuesto flexible', 'ritmo tranquilo'], 'max_visitas_por_dia' => 50], conVisita: true);
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('obtenerConfiguracionLLM')->twice()->andReturnNull();
        $repositorio->shouldReceive('crear')->once()->andReturn('solicitud-1');
        $repositorio->shouldReceive('obtener')->twice()->with('solicitud-1')->andReturn(['usuario_id' => 42]);
        $repositorio->shouldReceive('actualizar')->twice();

        $this->generarFirmado([
            'destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'indicaciones' => 'Algo económico, a un ritmo tranquilo.',
        ])->assertCreated()
            ->assertJsonCount(2, 'resultado.dias')
            ->assertJsonPath('resultado.presupuesto_maximo_aplicado', '450.00')
            ->assertJsonPath('resultado.dias.0.items.0.hora_inicio', '11:00')
            ->assertJsonPath('resultado.interpretacion.preferencias.1', 'ritmo tranquilo');
    }

    public function test_envia_solo_visitas_del_optimizador_y_omite_la_explicacion_si_intenta_agregar_ids(): void
    {
        $this->simular(['destino' => 'Huaraz', 'dias' => 1], conVisita: true, explicacion: [
            'explicacion' => 'Visita la Laguna.', 'entidad_id' => '999',
        ]);
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('obtenerConfiguracionLLM')->twice()->andReturnNull();
        $repositorio->shouldReceive('crear')->once()->andReturn('solicitud-1');
        $repositorio->shouldReceive('obtener')->twice()->with('solicitud-1')->andReturn(['usuario_id' => 42]);
        $repositorio->shouldReceive('actualizar')->twice();

        $this->generarFirmado([
            'fecha_inicio' => '2026-12-10', 'indicaciones' => 'Un día en Huaraz.',
        ])->assertCreated()
            ->assertJsonPath('resultado.dias.0.items.0.entidad_id', '11')
            ->assertJsonCount(1, 'resultado.dias.0.items')
            ->assertJsonMissingPath('resultado.explicacion_propuesta');

        Http::assertSent(function (Request $request): bool {
            if ($request->url() !== self::GEMINI) {
                return false;
            }

            $contexto = json_decode($request['contents'][0]['parts'][0]['text'], true);
            $visita = $contexto['propuesta_calculada']['dias'][0]['visitas'][0] ?? [];

            return $visita === [
                'nombre' => 'Laguna', 'tipo' => 'atractivo', 'hora_inicio' => '11:00',
                'hora_fin' => '12:00', 'costo_estimado' => '10.00',
            ] && ! isset($contexto['identidad'], $contexto['preferencias_guardadas']['turista_id']);
        });
    }

    #[DataProvider('escenariosRespaldo')]
    public function test_el_respaldo_determinista_solo_entrega_una_propuesta_viable(bool $habilitado, bool $conVisita, int $estado): void
    {
        config(['ia.openai' => ['clave' => 'prueba', 'modelo' => 'openai-test']]);
        $this->simular([], $conVisita, fallo: 503);
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('obtenerConfiguracionLLM')->once()->andReturn([
            'proveedor' => 'gemini', 'respaldo' => $habilitado ? 'openai' : null,
            'modelos' => ['gemini' => 'gemini-test', 'openai' => $habilitado ? 'openai-test' : null],
        ]);
        $repositorio->shouldReceive('crear')->once()->andReturn('solicitud-1');
        $repositorio->shouldReceive('obtener')->twice()->with('solicitud-1')->andReturn(['usuario_id' => 42]);
        $repositorio->shouldReceive('actualizar')->once()->with('solicitud-1', Mockery::on(fn (array $datos): bool => $datos['estado'] === 'procesando'));
        $repositorio->shouldReceive('actualizar')->once()->with('solicitud-1', Mockery::on(fn (array $datos): bool => $datos['estado'] === ($estado === 201 ? 'completada' : 'fallida')
            && $datos['historial']['respaldo_automatico'] === ['proveedor' => $habilitado, 'determinista' => $habilitado]
            && array_column($datos['historial']['intentos_llm'], 'error') === ($habilitado ? ['servicio_no_disponible', 'limite'] : ['servicio_no_disponible'])
            && $datos['historial']['estado_validacion'] === match ($estado) {
                201 => 'validada', 422 => 'sin_propuesta', default => 'no_ejecutada',
            } && is_int($datos['historial']['tiempos_ms']['total'])));

        $respuesta = $this->generarFirmado([
            'destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'indicaciones' => 'Quiero naturaleza.',
        ] + ($habilitado ? [] : ['fecha_fin' => '2026-12-10']))->assertStatus($estado);

        if ($estado === 201) {
            $respuesta->assertJsonPath('motor', 'determinista')
                ->assertJsonPath('resultado.interpretacion.respaldo_determinista', true)
                ->assertJsonPath('resultado.dias.0.items.0.entidad_id', '11');
        } elseif ($estado === 422) {
            $respuesta->assertJsonValidationErrors('indicaciones');
        } else {
            Http::assertNotSent(fn (Request $request): bool => $request->url() === self::OPENAI);
        }
    }

    public function test_un_respaldo_sin_configurar_no_impide_la_propuesta_determinista(): void
    {
        // Como en la nube: OpenAI figura como respaldo, pero no tiene clave ni modelo.
        config(['ia.respaldo' => 'openai', 'ia.openai' => ['clave' => null, 'modelo' => null]]);
        $this->simular([], conVisita: true, fallo: 503);
        $repositorio = $this->mock(SolicitudIARepository::class);
        $repositorio->shouldReceive('obtenerConfiguracionLLM')->once()->andReturnNull();
        $repositorio->shouldReceive('crear')->once()->andReturn('solicitud-1');
        $repositorio->shouldReceive('obtener')->twice()->with('solicitud-1')->andReturn(['usuario_id' => 42]);
        $repositorio->shouldReceive('actualizar')->once()->with('solicitud-1', Mockery::on(fn (array $datos): bool => $datos['estado'] === 'procesando'));
        $repositorio->shouldReceive('actualizar')->once()->with('solicitud-1', Mockery::on(fn (array $datos): bool => $datos['estado'] === 'completada'
            && $datos['historial']['respaldo_automatico'] === ['proveedor' => true, 'determinista' => true]
            && array_column($datos['historial']['intentos_llm'], 'error') === ['servicio_no_disponible', 'sin_configuracion']));

        $this->generarFirmado([
            'destino_id' => 4, 'fecha_inicio' => '2026-12-10',
            'indicaciones' => 'Naturaleza del 2026-12-10 - 2026-12-11. Escríbeme a ana@example.test o al 987 654 321',
        ])->assertCreated()
            ->assertJsonPath('motor', 'determinista')
            ->assertJsonPath('resultado.interpretacion.respaldo_determinista', true)
            ->assertJsonPath('resultado.dias.0.items.0.entidad_id', '11');

        Http::assertNotSent(fn (Request $request): bool => $request->url() === self::OPENAI);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::GEMINI
            && json_decode($request['contents'][0]['parts'][0]['text'], true)['indicaciones']
                === 'Naturaleza del 2026-12-10 - 2026-12-11. Escríbeme a [dato omitido] o al [dato omitido]');
    }

    public static function escenariosRespaldo(): array
    {
        return [
            'habilitado y viable' => [true, true, 201],
            'habilitado pero sin visitas viables' => [true, false, 422],
            'deshabilitado con formulario completo' => [false, true, 503],
        ];
    }

    private function simular(array $interpretacion, bool $conVisita = false, array $explicacion = [], ?int $fallo = null): void
    {
        $base = [
            'resumen' => 'Viaje', 'intereses' => [], 'preferencias' => [], 'explicacion' => '',
            'destino' => null, 'fecha_inicio' => null, 'fecha_fin' => null, 'dias' => null, 'presupuesto_maximo' => null, 'jornada_preferida' => null, 'max_visitas_por_dia' => null,
        ];
        $respuestas = Http::sequence()->push($this->respuestaGemini($interpretacion + $base));
        if ($conVisita) {
            $respuestas->push($this->respuestaGemini($explicacion + $base));
        }
        Http::fake([
            self::GEMINI => $fallo === null ? $respuestas : Http::response([], $fallo),
            self::OPENAI => Http::response([], 429),
            'https://catalogo.test/api/catalogo/atractivos/opciones' => Http::response(['data' => [
                'destinos' => [['id' => '4', 'nombre' => 'Huaraz', 'estado' => 'activo']],
                'categorias' => [['id' => '2', 'nombre' => 'Naturaleza'], ['id' => '5', 'nombre' => 'Aventura']],
            ]]),
            'https://catalogo.test/api/catalogo/destinos/4' => Http::response(['data' => ['id' => '4', 'estado' => 'activo', 'nombre' => 'Huaraz']]),
            'https://catalogo.test/api/catalogo/atractivos?*' => Http::response(['data' => [
                'data' => $conVisita ? [['id' => '11', 'destino_id' => '4', 'estado' => 'activo']] : [],
                'current_page' => 1, 'last_page' => 1,
            ]]),
            'https://catalogo.test/api/catalogo/atractivos/11' => Http::response(['data' => [
                'id' => '11', 'destino_id' => '4', 'estado' => 'activo', 'nombre' => 'Laguna',
                'costo_entrada' => '10.00', 'duracion_estimada_min' => 60,
                'horarios' => ['jueves' => ['abre' => '09:00', 'cierra' => '18:00']],
            ]]),
            'https://catalogo.test/*' => Http::response(['data' => ['data' => [], 'current_page' => 1, 'last_page' => 1]]),
        ]);
    }

    private function generarFirmado(array $datos): TestResponse
    {
        return $this->enviarFirmado('POST', self::RUTA, $datos + ['contexto' => self::CONTEXTO], ['org' => null]);
    }

    private function respuestaGemini(array $resultado): array
    {
        return ['candidates' => [[
            'finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($resultado)]]],
        ]], 'usageMetadata' => ['promptTokenCount' => 1200, 'candidatesTokenCount' => 150, 'thoughtsTokenCount' => 800, 'totalTokenCount' => 2150]];
    }
}
