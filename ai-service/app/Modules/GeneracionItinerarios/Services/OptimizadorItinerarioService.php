<?php

namespace App\Modules\GeneracionItinerarios\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class OptimizadorItinerarioService
{
    private const DIAS = ['domingo', 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];

    public function __construct(private readonly RecomendadorService $recomendador) {}

    /** Recibe el mismo contexto y los datos validados que el compositor inicial. */
    public function optimizar(array $datos, array $contexto): array
    {
        $inicio = CarbonImmutable::parse($datos['fecha_inicio'], 'UTC');
        $fin = CarbonImmutable::parse($datos['fecha_fin'], 'UTC');
        if ($fin->lessThan($inicio) || $fin->greaterThan($inicio->addDays(59))) {
            throw ValidationException::withMessages(['fecha_fin' => 'El viaje debe abarcar entre 1 y 60 días.']);
        }

        $reglas = $contexto['reglas_composicion'];
        $preferencias = $contexto['preferencias'];
        $jornada = ReglasPlanificacion::jornada($datos, $preferencias, $reglas['jornada_predeterminada']);
        $presupuesto = ReglasPlanificacion::centavos($datos['presupuesto_maximo'] ?? $preferencias['presupuesto_max'] ?? null);
        $intereses = $datos['categorias_interes'] ?? array_column($preferencias['categorias'] ?? [], 'id');
        $intereses = array_values(array_unique(array_map('strval', $intereses)));
        $maximo = $datos['max_visitas_por_dia'] ?? null;

        $dias = [];
        for ($fecha = $inicio; $fecha->lessThanOrEqualTo($fin); $fecha = $fecha->addDay()) {
            $dias[] = ['fecha' => $fecha->toDateString(), 'semana' => self::DIAS[$fecha->dayOfWeek], 'visitas' => [], 'minutos' => 0];
        }
        [$candidatos, $advertencias, $motivos] = $this->candidatos($contexto, $intereses, $dias, $jornada, $presupuesto);
        $desplazamientos = new DesplazamientosItinerario($contexto['rutas'] ?? []);
        $alternativas = [];
        $ordenes = [
            fn (array $a, array $b): int => $b['afinidad'] <=> $a['afinidad'],
            fn (array $a, array $b): int => $a['cierre'] <=> $b['cierre'],
            fn (array $a, array $b): int => ($a['costo'] ?? PHP_INT_MAX) <=> ($b['costo'] ?? PHP_INT_MAX),
        ];
        foreach ($ordenes as $ordenar) {
            usort($candidatos, fn (array $a, array $b): int => $ordenar($a, $b) ?: $a['orden'] <=> $b['orden']);
            foreach ([true, false] as $equilibrar) {
                $alternativas[] = $this->distribuir($candidatos, $dias, $presupuesto, $reglas['separacion_visitas_min'], $equilibrar, $desplazamientos, $maximo);
            }
        }

        $cobertura = max(array_column($alternativas, 'cobertura'));
        $comparables = array_values(array_filter($alternativas, fn (array $alternativa): bool => $alternativa['cobertura'] === $cobertura));
        $usarTraslados = ! in_array(null, array_column($comparables, 'traslados'), true);
        $compararCostos = ! in_array(null, array_column($comparables, 'costo'), true);
        foreach ($comparables as &$alternativa) {
            $alternativa['puntuacion'] = ReglasPlanificacion::puntuacion(
                array_column($alternativa['dias'], 'minutos'),
                $intereses === [] ? null : $alternativa['afinidad'],
                $usarTraslados ? $alternativa['traslados'] : null,
                array_map(count(...), array_column($alternativa['dias'], 'visitas')),
            );
        }
        unset($alternativa);
        usort($comparables, static fn (array $a, array $b): int => ($b['puntuacion'] <=> $a['puntuacion'])
            ?: ($b['afinidad'] <=> $a['afinidad'])
            ?: ($compararCostos ? $a['costo'] <=> $b['costo'] : 0));

        if ($comparables[0]['tope_aplicado']) {
            $advertencias[] = ['codigo' => 'MAXIMO_VISITAS_POR_DIA', 'restriccion' => 'max_visitas_por_dia', 'estado' => 'aplicada',
                'mensaje' => "Se aplicó el máximo de $maximo visitas por día que indicaste; algunas visitas posibles quedaron fuera."];
        }

        return $this->resultado($comparables[0], (string) $contexto['destino']['id'], $presupuesto, $advertencias, $motivos);
    }

    private function candidatos(array $contexto, array $intereses, array $dias, array $jornada, ?int $presupuesto): array
    {
        $aptos = $advertencias = $motivos = [];
        foreach ($this->recomendador->seleccionar($contexto, $intereses) as $orden => $entidad) {
            $costo = ReglasPlanificacion::centavos($entidad['costo_entrada'] ?? $entidad['costo'] ?? null);
            if ($presupuesto !== null && ($costo === null || $costo > $presupuesto)) {
                $motivos[$costo === null ? 'COSTO_NO_DISPONIBLE' : 'PRESUPUESTO_INSUFICIENTE'] = true;
                if ($costo === null) {
                    $advertencias[] = $this->aviso($entidad, 'COSTO_NO_DISPONIBLE', 'Se excluyó la visita porque su costo no se pudo verificar.');
                }

                continue;
            }

            $duracion = filter_var($entidad['duracion_estimada_min'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $estimada = $duracion === false;
            $duracion = $duracion ?: $contexto['reglas_composicion']['duracion_predeterminada_min'];
            $horarios = $entidad['horarios'] ?? [];
            if (($horarios === [] && $entidad['entidad_tipo'] === 'atractivo')
                || ($entidad['entidad_tipo'] === 'actividad' && ($entidad['horarios_configurados'] ?? false) !== true)) {
                $motivos['HORARIO_NO_PUBLICADO'] = true;
                $advertencias[] = $this->aviso($entidad, 'HORARIO_NO_PUBLICADO', 'Se excluyó la visita porque su horario no se pudo verificar.');

                continue;
            }

            $franjas = [];
            foreach ($dias as $indice => $dia) {
                $horario = $horarios[$dia['semana']] ?? [];
                $abre = ReglasPlanificacion::minutos($horario['abre'] ?? null);
                $cierra = ReglasPlanificacion::minutos($horario['cierra'] ?? null);
                if ($abre !== null && $cierra !== null && min($cierra, $jornada[1]) - max($abre, $jornada[0]) >= $duracion) {
                    $franjas[$indice] = [max($abre, $jornada[0]), min($cierra, $jornada[1])];
                }
            }
            if ($franjas === []) {
                $motivos[$horarios === [] ? 'CERRADO_ESE_DIA' : 'HORARIO_INCOMPATIBLE'] = true;

                continue;
            }

            $afinidad = $entidad['coincidencias_categorias'] / max(1, count($intereses));
            $cierre = min(array_column($franjas, 1));
            $aptos[] = compact('entidad', 'costo', 'duracion', 'estimada', 'franjas', 'afinidad', 'orden', 'cierre');
        }

        return [$aptos, $advertencias, $motivos];
    }

    private function distribuir(array $candidatos, array $dias, ?int $presupuesto, int $separacion, bool $equilibrar, DesplazamientosItinerario $desplazamientos, ?int $maximo = null): array
    {
        $total = $traslados = $visitas = 0;
        $afinidad = 0.0;
        $costoCompleto = $trasladosCompletos = true;
        $topeAplicado = false;
        $motivos = [];
        foreach ($candidatos as $candidato) {
            if ($presupuesto !== null && $total + $candidato['costo'] > $presupuesto) {
                $motivos['PRESUPUESTO_INSUFICIENTE'] = true;

                continue;
            }

            $indices = array_keys($candidato['franjas']);
            if ($equilibrar) {
                // Primero el día con menos visitas: con solo los minutos, cuatro visitas cortas «pesan» lo mismo que una larga.
                usort($indices, fn (int $a, int $b): int => (count($dias[$a]['visitas']) <=> count($dias[$b]['visitas']))
                    ?: ($dias[$a]['minutos'] <=> $dias[$b]['minutos']) ?: $a <=> $b);
            }
            $programada = $diaLleno = false;
            foreach ($indices as $indice) {
                if ($maximo !== null && count($dias[$indice]['visitas']) >= $maximo) {
                    $diaLleno = true;

                    continue;
                }
                [$inicio, $limite] = $candidato['franjas'][$indice];
                $anteriores = $dias[$indice]['visitas'];
                $anterior = $anteriores === [] ? null : $anteriores[array_key_last($anteriores)];
                $tramo = null;
                $traslado = 0;
                if ($anterior !== null) {
                    $tramo = $desplazamientos->estimar($anterior['entidad'], $candidato['entidad']);
                    $traslado = $tramo['tiempo_a_pie_estimado_min'];
                    $tramo['minutos_reservados'] = max($separacion, $traslado ?? 0);
                    $inicio = max($inicio, $anterior['fin'] + $tramo['minutos_reservados']);
                }
                $fin = $inicio + $candidato['duracion'];
                if ($fin > $limite) {
                    continue;
                }

                $dias[$indice]['visitas'][] = $candidato + compact('inicio', 'fin', 'tramo');
                $dias[$indice]['minutos'] += $candidato['duracion'];
                $total += $candidato['costo'] ?? 0;
                $traslados += $traslado ?? 0;
                $costoCompleto = $costoCompleto && $candidato['costo'] !== null;
                $trasladosCompletos = $trasladosCompletos && $traslado !== null;
                $afinidad += $candidato['afinidad'];
                $visitas++;
                $programada = true;
                break;
            }
            if (! $programada) {
                // Quedó fuera por el tope si al menos un día donde podía ir ya estaba lleno.
                $topeAplicado = $topeAplicado || $diaLleno;
                $motivos[$diaLleno ? 'MAXIMO_VISITAS_POR_DIA' : 'HORARIO_INCOMPATIBLE'] = true;
            }
        }

        return [
            'dias' => $dias, 'cobertura' => [count(array_filter(array_column($dias, 'minutos'))), $visitas],
            'afinidad' => $afinidad / max(1, $visitas), 'costo' => $costoCompleto ? $total : null,
            'traslados' => $trasladosCompletos ? $traslados : null, 'motivos' => $motivos,
            'tope_aplicado' => $topeAplicado,
        ];
    }

    private function resultado(array $alternativa, string $destino, ?int $presupuesto, array $advertencias, array $motivos): array
    {
        $dias = [];
        foreach ($alternativa['dias'] as $indice => $dia) {
            $items = [];
            $tramos = [];
            foreach ($dia['visitas'] as $posicion => $visita) {
                $entidad = $visita['entidad'];
                $items[] = [
                    'entidad_tipo' => $entidad['entidad_tipo'], 'entidad_id' => $entidad['entidad_id'],
                    'hora_inicio' => ReglasPlanificacion::hora($visita['inicio']), 'hora_fin' => ReglasPlanificacion::hora($visita['fin']),
                    'costo_estimado' => ReglasPlanificacion::importe($visita['costo']),
                ];
                if ($visita['tramo'] !== null) {
                    $tramos[] = ['desde_visita' => $posicion, 'hasta_visita' => $posicion + 1] + $visita['tramo'];
                }
                if ($visita['estimada']) {
                    $advertencias[] = $this->aviso($entidad, 'DURACION_ESTIMADA', 'Se usó la duración predeterminada.', $dia['fecha']);
                }
                if ($visita['costo'] === null) {
                    $advertencias[] = $this->aviso($entidad, 'COSTO_NO_DISPONIBLE', 'La visita no tiene un costo verificable.', $dia['fecha']);
                }
            }
            $dias[] = ['numero_dia' => $indice + 1, 'fecha' => $dia['fecha'], 'items' => $items, 'desplazamientos' => $tramos];
            if ($items === []) {
                $advertencias[] = ['codigo' => 'DIA_SIN_VISITAS', 'fecha' => $dia['fecha'], 'mensaje' => 'No se encontraron visitas viables para este día.',
                    'motivos' => array_keys($motivos + $alternativa['motivos']) ?: ['SIN_CANDIDATOS_DISPONIBLES']];
            }
        }
        if ($alternativa['traslados'] === null) {
            $advertencias[] = ['codigo' => 'DESPLAZAMIENTO_NO_VERIFICABLE', 'restriccion' => 'desplazamiento', 'estado' => 'no_verificable',
                'mensaje' => 'Faltan coordenadas válidas de una o más visitas. Se reservó la separación mínima en esos tramos, cuya duración de viaje es desconocida.'];
        }

        $puntuacion = round($alternativa['puntuacion'], 2);

        return [
            'estado_propuesta' => match ($alternativa['cobertura'][0]) {
                0 => 'sin_propuesta',
                count($dias) => 'completa',
                default => 'parcial',
            },
            'destino_id' => $destino, 'moneda' => 'PEN',
            'presupuesto_maximo_aplicado' => ReglasPlanificacion::importe($presupuesto),
            'costo_total_estimado' => ReglasPlanificacion::importe($alternativa['costo']),
            'dias' => $dias, 'advertencias' => $advertencias,
            'puntuacion' => floor($puntuacion) === $puntuacion ? (int) $puntuacion : $puntuacion,
        ];
    }

    private function aviso(array $entidad, string $codigo, string $mensaje, ?string $fecha = null): array
    {
        $restriccion = match ($codigo) {
            'COSTO_NO_DISPONIBLE' => 'presupuesto',
            'DURACION_ESTIMADA' => 'duracion_visita',
            default => 'horario_atencion',
        };

        return ['codigo' => $codigo, 'restriccion' => $restriccion, 'estado' => 'no_verificable', 'mensaje' => $mensaje,
            'entidad_tipo' => $entidad['entidad_tipo'], 'entidad_id' => $entidad['entidad_id']]
            + ($fecha === null ? [] : ['fecha' => $fecha]);
    }
}
