<?php

namespace App\Console\Commands;

use App\Modules\GeneracionItinerarios\Services\DesplazamientosItinerario;
use App\Modules\GeneracionItinerarios\Services\GeneracionItinerarioService;
use App\Modules\GeneracionItinerarios\Services\OptimizadorItinerarioService;
use App\Modules\GeneracionItinerarios\Services\ReglasPlanificacion;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class CompararItinerarios extends Command
{
    protected $signature = 'itinerarios:comparar {--repeticiones=100 : Ejecuciones por motor y escenario}';

    protected $description = 'Compara el compositor inicial y el optimizador con escenarios controlados';

    private const DIAS = ['domingo', 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];

    public function handle(GeneracionItinerarioService $inicial, OptimizadorItinerarioService $optimizador): int
    {
        $repeticiones = filter_var($this->option('repeticiones'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
        if ($repeticiones === false) {
            $this->error('Indica entre 1 y 10000 repeticiones.');

            return self::INVALID;
        }

        $filas = [];
        $optimizadorValido = true;
        foreach ($this->escenarios() as $nombre => [$datos, $contexto]) {
            $motores = ['Inicial' => $inicial->componer(...), 'Optimizado' => $optimizador->optimizar(...)];
            $mediciones = [];
            foreach ($motores as $motor => $componer) {
                $resultado = $componer($datos, $contexto);
                $tiempos = [];
                for ($i = 0; $i < $repeticiones; $i++) {
                    $inicio = hrtime(true);
                    $componer($datos, $contexto);
                    $tiempos[] = (hrtime(true) - $inicio) / 1_000_000;
                }
                sort($tiempos, SORT_NUMERIC);
                $mediana = ($tiempos[intdiv($repeticiones - 1, 2)] + $tiempos[intdiv($repeticiones, 2)]) / 2;
                $mediciones[$motor] = $this->evaluar($resultado, $datos, $contexto) + ['mediana' => $mediana];
            }

            $a = $mediciones['Inicial'];
            $b = $mediciones['Optimizado'];
            $optimizadorValido = $optimizadorValido && $b['incumplimientos'] === [];
            $comparables = $a['incumplimientos'] === [] && $b['incumplimientos'] === []
                && $a['cobertura'] === $b['cobertura'] && $a['cobertura'][1] > 0;
            $usarTraslados = $a['traslados'] !== null && $b['traslados'] !== null;
            foreach ($mediciones as $motor => $medicion) {
                $puntuacion = $comparables ? ReglasPlanificacion::puntuacion(
                    $medicion['cargas'], $medicion['afinidad'], $usarTraslados ? $medicion['traslados'] : null
                ) : null;
                $filas[] = [
                    $nombre, $motor, implode(' / ', $medicion['cobertura']),
                    $medicion['incumplimientos'] === [] ? 'Cumple' : implode(', ', $medicion['incumplimientos']),
                    $puntuacion === null ? '—' : number_format($puntuacion, 2, '.', ''),
                    $medicion['traslados'] ?? '—',
                    $medicion['presupuesto_usado'] === null ? '—' : number_format($medicion['presupuesto_usado'], 1, '.', '').' %',
                    number_format($medicion['mediana'], 3, '.', ''),
                ];
            }
        }

        $this->table(['Escenario', 'Motor', 'Días / visitas', 'Restricciones', 'Puntuación', 'Traslado (min)', 'Presupuesto usado', 'Mediana (ms)'], $filas);
        $this->line('— indica una métrica desconocida, no aplicable o sin una alternativa válida de igual cobertura.');
        $this->line('Los tiempos miden solo la composición en memoria tras una ejecución de calentamiento.');

        return $optimizadorValido ? self::SUCCESS : self::FAILURE;
    }

    private function evaluar(array $resultado, array $datos, array $contexto): array
    {
        $candidatos = [
            'atractivo' => array_column($contexto['atractivos'], null, 'id'),
            'actividad' => array_column($contexto['actividades'], null, 'id'),
        ];
        $desplazamientos = new DesplazamientosItinerario($contexto['rutas']);
        [$abreJornada, $cierraJornada] = ReglasPlanificacion::jornada($datos, null, $contexto['reglas_composicion']['jornada_predeterminada']);
        $tope = ReglasPlanificacion::centavos($datos['presupuesto_maximo']);
        $cargas = $incumplimientos = [];
        $costo = $traslados = $visitas = $coincidencias = 0;
        $costoConocido = $trasladosConocidos = true;
        foreach ($resultado['dias'] as $dia) {
            $fecha = $dia['fecha'];
            $semana = self::DIAS[CarbonImmutable::parse($fecha, 'UTC')->dayOfWeek];
            $carga = 0;
            $anterior = null;
            $finAnterior = null;
            if ($fecha < $datos['fecha_inicio'] || $fecha > $datos['fecha_fin']) {
                $incumplimientos['fechas'] = true;
            }
            foreach ($dia['items'] as $item) {
                $registro = $candidatos[$item['entidad_tipo']][$item['entidad_id']] ?? null;
                if ($registro === null) {
                    $incumplimientos['entidad'] = true;

                    continue;
                }
                $entidad = $registro + $item;
                $inicio = ReglasPlanificacion::minutos($item['hora_inicio']);
                $fin = ReglasPlanificacion::minutos($item['hora_fin']);
                $horario = $entidad['horarios'][$semana] ?? [];
                $abre = ReglasPlanificacion::minutos($horario['abre'] ?? null);
                $cierra = ReglasPlanificacion::minutos($horario['cierra'] ?? null);
                if ($inicio === null || $fin === null || $abre === null || $cierra === null
                    || $inicio < max($abre, $abreJornada) || $fin > min($cierra, $cierraJornada)
                    || $fin - $inicio < $entidad['duracion_estimada_min']) {
                    $incumplimientos['horarios'] = true;
                }
                if ($anterior !== null) {
                    if ($inicio < $finAnterior) {
                        $incumplimientos['solapamiento'] = true;
                    }
                    $tramo = $desplazamientos->estimar($anterior, $entidad)['tiempo_a_pie_estimado_min'];
                    $traslados += $tramo ?? 0;
                    $trasladosConocidos = $trasladosConocidos && $tramo !== null;
                    if ($inicio - $finAnterior < max($contexto['reglas_composicion']['separacion_visitas_min'], $tramo ?? 0)) {
                        $incumplimientos['separación'] = true;
                    }
                }
                $importe = ReglasPlanificacion::centavos($entidad['costo_entrada'] ?? $entidad['costo'] ?? null);
                $costo += $importe ?? 0;
                $costoConocido = $costoConocido && $importe !== null;
                $coincidencias += count(array_intersect($datos['categorias_interes'], array_column($entidad['categorias'], 'id')));
                $visitas++;
                $carga += max(0, $fin - $inicio);
                $anterior = $entidad;
                $finAnterior = $fin;
            }
            $cargas[] = $carga;
        }
        if ($tope !== null && (! $costoConocido || $costo > $tope)) {
            $incumplimientos['presupuesto'] = true;
        }

        return [
            'cobertura' => [count(array_filter($cargas)), $visitas],
            'cargas' => $cargas,
            'incumplimientos' => array_keys($incumplimientos),
            'afinidad' => $datos['categorias_interes'] === [] ? null : $coincidencias / (max(1, $visitas) * count($datos['categorias_interes'])),
            'traslados' => $trasladosConocidos ? $traslados : null,
            'presupuesto_usado' => $costoConocido && $tope > 0 ? 100 * $costo / $tope : null,
        ];
    }

    private function escenarios(): array
    {
        $datos = [
            'destino_id' => 4, 'fecha_inicio' => '2026-12-10', 'fecha_fin' => '2026-12-10',
            'presupuesto_maximo' => '50.00', 'jornada_preferida' => 'manana', 'categorias_interes' => [2],
        ];
        $contexto = [
            'destino' => ['id' => '4'], 'preferencias' => null, 'actividades' => [], 'rutas' => [],
            'reglas_composicion' => ['jornada_predeterminada' => ['inicio' => '09:00', 'fin' => '18:00'], 'duracion_predeterminada_min' => 90, 'separacion_visitas_min' => 30],
        ];
        $base = [
            'destino_id' => '4', 'estado' => 'activo', 'costo_entrada' => '10.00', 'duracion_estimada_min' => 60,
            'latitud' => 0, 'longitud' => 0, 'categorias' => [['id' => 2]],
            'horarios' => ['jueves' => ['abre' => '09:00', 'cierra' => '13:00'], 'viernes' => ['abre' => '09:00', 'cierra' => '13:00']],
        ];

        return [
            'Equilibrio entre días' => [['fecha_fin' => '2026-12-11'] + $datos, $contexto + ['atractivos' => array_map(fn (int $id): array => ['id' => (string) $id] + $base, range(1, 4))]],
            'Ventanas estrechas' => [$datos, $contexto + ['atractivos' => [
                ['id' => '1', 'horarios' => ['jueves' => ['abre' => '11:00', 'cierra' => '12:00']]] + $base,
                ['id' => '2', 'horarios' => ['jueves' => ['abre' => '09:00', 'cierra' => '10:00']]] + $base,
            ]]],
            'Orden de desplazamiento' => [$datos, $contexto + ['atractivos' => [
                ['id' => '1'] + $base,
                ['id' => '2', 'longitud' => 0.017, 'costo_entrada' => '15.00'] + $base,
                ['id' => '3', 'longitud' => 0.0085, 'costo_entrada' => '12.00'] + $base,
            ]]],
            'Horario sin publicar' => [$datos, $contexto + ['atractivos' => [
                ['id' => '1', 'horarios' => []] + $base, ['id' => '2'] + $base,
            ]]],
            'Presupuesto ajustado' => [$datos, $contexto + ['atractivos' => [
                ['id' => '1', 'costo_entrada' => '30.00'] + $base,
                ['id' => '2', 'costo_entrada' => '15.00'] + $base,
                ['id' => '3', 'costo_entrada' => '15.00'] + $base,
                ['id' => '4', 'costo_entrada' => '15.00'] + $base,
            ]]],
            'Actividad y atractivo' => [$datos, array_replace($contexto, [
                'actividades' => [[
                    'id' => '1', 'costo_entrada' => null, 'costo' => '20.00', 'horarios_configurados' => true,
                    'horarios' => ['jueves' => ['abre' => '11:00', 'cierra' => '12:00']],
                ] + $base],
                'atractivos' => [[
                    'id' => '1', 'horarios' => ['jueves' => ['abre' => '09:00', 'cierra' => '10:00']],
                ] + $base],
            ])],
            'Traslado sin coordenadas' => [$datos, $contexto + ['atractivos' => [
                ['id' => '1'] + $base,
                ['id' => '2', 'longitud' => null] + $base,
            ]]],
        ];
    }
}
