<?php

namespace Tests\Unit;

use App\Modules\GeneracionItinerarios\Services\ContextoTuristicoService;
use App\Modules\GeneracionItinerarios\Services\GeneracionItinerarioService;
use App\Modules\GeneracionItinerarios\Services\OptimizadorItinerarioService;
use App\Modules\GeneracionItinerarios\Services\RecomendadorService;
use App\Modules\GeneracionItinerarios\Services\ValidadorPropuestaItinerario;
use App\Modules\SolicitudesIA\Services\SolicitudIAService;
use PHPUnit\Framework\TestCase;

class GeneracionItinerarioServiceTest extends TestCase
{
    public function test_distribuye_visitas_segun_apertura_jornada_y_presupuesto_acumulado(): void
    {
        $base = ['destino_id' => '4', 'estado' => 'activo', 'duracion_estimada_min' => 60];
        $contexto = $this->contexto([
            ['id' => '1', 'costo_entrada' => '0.20', 'horarios' => ['viernes' => ['abre' => '10:00', 'cierra' => '11:00']]] + $base,
            ['id' => '2', 'costo_entrada' => '0.10', 'horarios' => ['jueves' => ['abre' => '10:00', 'cierra' => '11:00']]] + $base,
            ['id' => '3', 'costo_entrada' => '0.00', 'horarios' => ['jueves' => ['abre' => '11:00', 'cierra' => '13:00']]] + $base,
            ['id' => '4', 'costo_entrada' => '0.21', 'horarios' => ['viernes' => ['abre' => '11:00', 'cierra' => '13:00']]] + $base,
            ['id' => '5', 'costo_entrada' => '0.00', 'horarios' => ['viernes' => ['abre' => '12:30', 'cierra' => '16:00']]] + $base,
        ]);
        $servicio = new GeneracionItinerarioService(new ContextoTuristicoService, new RecomendadorService, $this->createStub(SolicitudIAService::class), new OptimizadorItinerarioService(new RecomendadorService), new ValidadorPropuestaItinerario);

        $resultado = $servicio->componer($this->datos(['presupuesto_maximo' => 0.30]), $contexto);

        self::assertSame('parcial', $resultado['estado_propuesta']);
        self::assertSame('0.30', $resultado['costo_total_estimado']);
        self::assertSame(['2', '3'], array_column($resultado['dias'][0]['items'], 'entidad_id'));
        self::assertSame(['10:00', '11:30'], array_column($resultado['dias'][0]['items'], 'hora_inicio'));
        self::assertSame(['1'], array_column($resultado['dias'][1]['items'], 'entidad_id'));
        self::assertSame([], $resultado['dias'][2]['items']);
        self::assertSame(['DIA_SIN_VISITAS'], array_column($resultado['advertencias'], 'codigo'));
        self::assertSame(['PRESUPUESTO_INSUFICIENTE', 'CERRADO_ESE_DIA'], $resultado['advertencias'][0]['motivos']);
    }

    public function test_informa_los_datos_faltantes_y_distingue_entre_presupuesto_cero_y_sin_tope(): void
    {
        $contexto = $this->contexto([['id' => '1', 'destino_id' => '4', 'estado' => 'activo']]);
        $servicio = new GeneracionItinerarioService(new ContextoTuristicoService, new RecomendadorService, $this->createStub(SolicitudIAService::class), new OptimizadorItinerarioService(new RecomendadorService), new ValidadorPropuestaItinerario);
        $datos = $this->datos(['fecha_fin' => '2026-12-10']);

        $sinTope = $servicio->componer($datos, $contexto);
        self::assertSame('completa', $sinTope['estado_propuesta']);
        self::assertNull($sinTope['costo_total_estimado']);
        self::assertSame('10:30', $sinTope['dias'][0]['items'][0]['hora_fin']);
        self::assertSame(['HORARIO_NO_PUBLICADO', 'DURACION_ESTIMADA', 'COSTO_NO_DISPONIBLE'], array_column($sinTope['advertencias'], 'codigo'));

        $conTope = $servicio->componer($datos + ['presupuesto_maximo' => 0], $contexto);
        self::assertSame('sin_propuesta', $conTope['estado_propuesta']);
        self::assertSame('0.00', $conTope['presupuesto_maximo_aplicado']);
        self::assertSame(['COSTO_NO_DISPONIBLE', 'DIA_SIN_VISITAS'], array_column($conTope['advertencias'], 'codigo'));
        self::assertSame(['COSTO_NO_DISPONIBLE'], $conTope['advertencias'][1]['motivos']);
    }

    public function test_actividades_sin_horario_no_se_programan_y_las_publicadas_respetan_dia_y_franja(): void
    {
        $contexto = $this->contexto([]);
        $base = ['destino_id' => '4', 'estado' => 'activo', 'costo' => '0.00', 'duracion_estimada_min' => 60];
        $contexto['actividades'] = [
            ['id' => '1', 'horarios_configurados' => false, 'horarios' => []] + $base,
            ['id' => '2', 'horarios_configurados' => true, 'horarios' => ['jueves' => ['abre' => '10:00', 'cierra' => '11:00']]] + $base,
            ['id' => '3', 'horarios_configurados' => true, 'horarios' => []] + $base,
            ['id' => '4', 'horarios_configurados' => true, 'horarios' => ['viernes' => ['abre' => '10:00', 'cierra' => '11:00']]] + $base,
            ['id' => '5', 'duracion_estimada_min' => 120, 'horarios_configurados' => true, 'horarios' => ['jueves' => ['abre' => '12:00', 'cierra' => '13:00']]] + $base,
            ['id' => '6', 'horarios_configurados' => true, 'horarios' => ['jueves' => ['abre' => '25:00', 'cierra' => '26:00']]] + $base,
        ];
        $servicio = new GeneracionItinerarioService(new ContextoTuristicoService, new RecomendadorService, $this->createStub(SolicitudIAService::class), new OptimizadorItinerarioService(new RecomendadorService), new ValidadorPropuestaItinerario);
        $resultado = $servicio->componer($this->datos(['fecha_fin' => '2026-12-10']), $contexto);
        self::assertCount(1, $resultado['dias'][0]['items']);
        self::assertSame('2', $resultado['dias'][0]['items'][0]['entidad_id']);
        self::assertSame('10:00', $resultado['dias'][0]['items'][0]['hora_inicio']);
        self::assertSame('11:00', $resultado['dias'][0]['items'][0]['hora_fin']);
        self::assertContains('HORARIO_NO_PUBLICADO', array_column($resultado['advertencias'], 'codigo'));
    }

    private function contexto(array $atractivos): array
    {
        return [
            'destino' => ['id' => '4'],
            'preferencias' => null,
            'reglas_composicion' => [
                'jornada_predeterminada' => ['inicio' => '09:00', 'fin' => '18:00'],
                'duracion_predeterminada_min' => 90,
                'separacion_visitas_min' => 30,
            ],
            'atractivos' => $atractivos,
            'actividades' => [],
            'establecimientos' => [],
        ];
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + [
            'destino_id' => 4,
            'fecha_inicio' => '2026-12-10',
            'fecha_fin' => '2026-12-12',
            'jornada_preferida' => 'manana',
        ];
    }
}
