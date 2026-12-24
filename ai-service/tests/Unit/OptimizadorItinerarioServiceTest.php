<?php

namespace Tests\Unit;

use App\Modules\GeneracionItinerarios\Services\OptimizadorItinerarioService;
use App\Modules\GeneracionItinerarios\Services\RecomendadorService;
use PHPUnit\Framework\TestCase;

class OptimizadorItinerarioServiceTest extends TestCase
{
    public function test_compara_alternativas_validas_y_reparte_las_visitas_sin_exceder_el_presupuesto(): void
    {
        $base = [
            'destino_id' => '4', 'estado' => 'activo', 'costo_entrada' => '10.00',
            'duracion_estimada_min' => 60, 'latitud' => 0, 'longitud' => 0,
            'categorias' => [['id' => 2]],
            'horarios' => ['jueves' => ['abre' => '09:00', 'cierra' => '13:00'], 'viernes' => ['abre' => '09:00', 'cierra' => '13:00']],
        ];
        $contexto = $this->contexto([
            ['id' => '1', 'horarios' => []] + $base,
            ['id' => '2', 'costo_entrada' => '25.00'] + $base,
            ['id' => '3'] + $base,
            ['id' => '4'] + $base,
            ['id' => '5', 'costo_entrada' => null] + $base,
        ]);
        $servicio = new OptimizadorItinerarioService(new RecomendadorService);

        $resultado = $servicio->optimizar($this->datos(['fecha_fin' => '2026-12-11']), $contexto);

        self::assertSame('completa', $resultado['estado_propuesta']);
        self::assertSame('20.00', $resultado['costo_total_estimado']);
        self::assertSame(['3', '4'], array_map(fn (array $dia) => $dia['items'][0]['entidad_id'], $resultado['dias']));
        self::assertSame(100, $resultado['puntuacion']);
        self::assertSame(['HORARIO_NO_PUBLICADO', 'COSTO_NO_DISPONIBLE'], array_column($resultado['advertencias'], 'codigo'));
    }

    public function test_reserva_el_desplazamiento_estimado_y_admite_una_estimacion_desconocida_sin_puntuarla(): void
    {
        $base = [
            'destino_id' => '4', 'estado' => 'activo', 'costo_entrada' => '10.00',
            'duracion_estimada_min' => 60, 'latitud' => 0, 'longitud' => 0,
            'horarios' => ['jueves' => ['abre' => '09:00', 'cierra' => '13:00']],
        ];
        $servicio = new OptimizadorItinerarioService(new RecomendadorService);
        $contexto = $this->contexto([['id' => '1'] + $base, ['id' => '2', 'longitud' => 0.03] + $base]);

        $datos = $this->datos(['categorias_interes' => []]);
        $resultado = $servicio->optimizar($datos, $contexto);

        self::assertSame(['09:00', '10:51'], array_column($resultado['dias'][0]['items'], 'hora_inicio'));
        self::assertSame(62.22, $resultado['puntuacion']);
        self::assertSame([
            'desde_visita' => 1, 'hasta_visita' => 2, 'distancia_linea_recta_km' => 3.336,
            'tiempo_a_pie_estimado_min' => 51, 'rutas_registradas' => [], 'minutos_reservados' => 51,
        ], $resultado['dias'][0]['desplazamientos'][0]);

        $contexto['atractivos'][1]['longitud'] = null;
        $resultado = $servicio->optimizar($datos, $contexto);
        self::assertSame(['09:00', '10:30'], array_column($resultado['dias'][0]['items'], 'hora_inicio'));
        self::assertSame(['DESPLAZAMIENTO_NO_VERIFICABLE'], array_column($resultado['advertencias'], 'codigo'));
        self::assertNull($resultado['dias'][0]['desplazamientos'][0]['tiempo_a_pie_estimado_min']);
    }

    public function test_usa_coordenadas_de_paradas_y_separa_las_distancias_registradas_de_la_estimacion(): void
    {
        $base = [
            'destino_id' => '4', 'estado' => 'activo', 'costo_entrada' => '10.00',
            'duracion_estimada_min' => 60,
            'horarios' => ['jueves' => ['abre' => '09:00', 'cierra' => '13:00']],
        ];
        $primera = ['atractivo_id' => '1', 'orden' => 1, 'atractivo' => ['latitud' => 0, 'longitud' => 0]];
        $segunda = ['atractivo_id' => '2', 'orden' => 2, 'atractivo' => ['latitud' => 0, 'longitud' => 0.03]];
        $contexto = $this->contexto([['id' => '1'] + $base, ['id' => '2'] + $base]);
        $contexto['rutas'] = [
            ['id' => '8', 'distancia_km' => '9.00', 'paradas' => [$segunda, $primera]],
            ['id' => '9', 'distancia_km' => '25.00', 'paradas' => [$primera, $segunda, ['atractivo_id' => '3', 'orden' => 3]]],
        ];
        $servicio = new OptimizadorItinerarioService(new RecomendadorService);
        $resultado = $servicio->optimizar($this->datos(), $contexto);
        $tramo = $resultado['dias'][0]['desplazamientos'][0];

        self::assertSame(3.336, $tramo['distancia_linea_recta_km']);
        self::assertSame(51, $tramo['tiempo_a_pie_estimado_min']);
        self::assertSame('10:51', $resultado['dias'][0]['items'][1]['hora_inicio']);
        self::assertSame([
            ['ruta_id' => '8', 'distancia_tramo_registrada_km' => 9.0],
            ['ruta_id' => '9', 'distancia_tramo_registrada_km' => null],
        ], $tramo['rutas_registradas']);
    }

    public function test_reparte_por_numero_de_visitas_y_no_supera_el_maximo_por_dia(): void
    {
        $base = [
            'destino_id' => '4', 'estado' => 'activo', 'costo_entrada' => '10.00',
            'duracion_estimada_min' => 30, 'latitud' => 0, 'longitud' => 0, 'categorias' => [['id' => 2]],
            'horarios' => ['jueves' => ['abre' => '09:00', 'cierra' => '18:00'], 'viernes' => ['abre' => '09:00', 'cierra' => '18:00']],
        ];
        // Una visita larga y cuatro cortas: por minutos, las cuatro cortas «equilibran» a la larga en un mismo día.
        $contexto = $this->contexto([
            ['id' => '1', 'duracion_estimada_min' => 240] + $base,
            ['id' => '2'] + $base, ['id' => '3'] + $base, ['id' => '4'] + $base, ['id' => '5'] + $base,
        ]);
        $servicio = new OptimizadorItinerarioService(new RecomendadorService);
        $datos = $this->datos(['fecha_fin' => '2026-12-11', 'presupuesto_maximo' => null, 'jornada_preferida' => 'completa']);
        $visitasPorDia = fn (array $resultado): array => array_map(fn (array $dia): int => count($dia['items']), $resultado['dias']);

        $resultado = $servicio->optimizar($datos, $contexto);
        self::assertSame(5, array_sum($visitasPorDia($resultado)));
        self::assertLessThanOrEqual(1, abs($visitasPorDia($resultado)[0] - $visitasPorDia($resultado)[1]));
        self::assertNotContains('MAXIMO_VISITAS_POR_DIA', array_column($resultado['advertencias'], 'codigo'));

        $resultado = $servicio->optimizar($datos + ['max_visitas_por_dia' => 2], $contexto);
        self::assertSame([2, 2], $visitasPorDia($resultado));
        self::assertContains('MAXIMO_VISITAS_POR_DIA', array_column($resultado['advertencias'], 'codigo'));
        self::assertSame('completa', $resultado['estado_propuesta']);

        // Un tope que no deja nada fuera no genera aviso.
        $resultado = $servicio->optimizar($datos + ['max_visitas_por_dia' => 3], $contexto);
        self::assertSame(5, array_sum($visitasPorDia($resultado)));
        self::assertNotContains('MAXIMO_VISITAS_POR_DIA', array_column($resultado['advertencias'], 'codigo'));
    }

    private function contexto(array $atractivos): array
    {
        return [
            'destino' => ['id' => '4'], 'preferencias' => null, 'atractivos' => $atractivos, 'actividades' => [],
            'reglas_composicion' => [
                'jornada_predeterminada' => ['inicio' => '09:00', 'fin' => '18:00'],
                'duracion_predeterminada_min' => 90, 'separacion_visitas_min' => 30,
            ],
        ];
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + [
            'destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10',
            'presupuesto_maximo' => '20.00', 'categorias_interes' => [2], 'jornada_preferida' => 'manana',
        ];
    }
}
