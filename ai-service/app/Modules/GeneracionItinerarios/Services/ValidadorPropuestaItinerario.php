<?php

namespace App\Modules\GeneracionItinerarios\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class ValidadorPropuestaItinerario
{
    private const DIAS = ['domingo', 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];

    public function validar(array $propuesta, array $datos, array $contexto): array
    {
        $errores = [];
        $destino = (string) $datos['destino_id'];
        if (($propuesta['destino_id'] ?? null) !== $destino
            || (string) $contexto['destino']['id'] !== $destino || $contexto['destino']['estado'] !== 'activo') {
            $errores['destino_id'] = 'La propuesta debe corresponder al destino activo de la solicitud.';
        }

        $inicioViaje = CarbonImmutable::parse($datos['fecha_inicio'], 'UTC');
        $finViaje = CarbonImmutable::parse($datos['fecha_fin'], 'UTC');
        $dias = (int) $inicioViaje->diffInDays($finViaje) + 1;
        if (! is_array($propuesta['dias'] ?? null) || ! array_is_list($propuesta['dias']) || count($propuesta['dias']) !== $dias) {
            throw ValidationException::withMessages($errores + ['dias' => 'La propuesta debe cubrir todas las fechas solicitadas.']);
        }

        $reglas = $contexto['reglas_composicion'];
        $preferencias = $contexto['preferencias'];
        $jornada = ReglasPlanificacion::jornada($datos, $preferencias, $reglas['jornada_predeterminada']);
        $presupuesto = ReglasPlanificacion::centavos($datos['presupuesto_maximo'] ?? $preferencias['presupuesto_max'] ?? null);
        $catalogo = [
            'atractivo' => array_column($contexto['atractivos'], null, 'id'),
            'actividad' => array_column($contexto['actividades'], null, 'id'),
        ];
        $desplazamientos = new DesplazamientosItinerario($contexto['rutas'] ?? []);
        $total = 0;
        $totalConocido = true;
        $hayTrasladosDesconocidos = false;
        foreach ($propuesta['dias'] as $indice => &$dia) {
            $fecha = $inicioViaje->addDays($indice);
            if (($dia['fecha'] ?? null) !== $fecha->toDateString() || ($dia['numero_dia'] ?? null) !== $indice + 1) {
                $errores["dias.$indice.fecha"] = 'La fecha de la propuesta no coincide con el rango del viaje.';
            }
            if (! is_array($dia) || ! is_array($dia['items'] ?? null) || ! array_is_list($dia['items'])) {
                $errores["dias.$indice.items"] = 'Las visitas deben formar una lista cronológica.';

                continue;
            }
            if (isset($datos['max_visitas_por_dia']) && count($dia['items']) > $datos['max_visitas_por_dia']) {
                $errores["dias.$indice.items"] = 'El día supera el máximo de visitas por día indicado.';
            }

            $dia['desplazamientos'] = [];
            $anterior = null;
            $finAnterior = null;
            foreach ($dia['items'] as $posicion => $item) {
                $campo = "dias.$indice.items.$posicion";
                $tipo = $item['entidad_tipo'] ?? '';
                $id = $item['entidad_id'] ?? '';
                $entidad = is_string($tipo) && is_string($id) ? ($catalogo[$tipo][$id] ?? null) : null;
                if ($entidad === null || ($entidad['estado'] ?? null) !== 'activo' || (string) ($entidad['destino_id'] ?? '') !== $destino) {
                    $errores["$campo.entidad_id"] = 'La visita no existe o no está disponible en el destino.';

                    continue;
                }
                $entidad = ['entidad_tipo' => $tipo, 'entidad_id' => $id] + $entidad;

                $costo = ReglasPlanificacion::centavos($entidad['costo_entrada'] ?? $entidad['costo'] ?? null);
                if (($item['costo_estimado'] ?? null) !== ReglasPlanificacion::importe($costo) || ($presupuesto !== null && $costo === null)) {
                    $errores["$campo.costo_estimado"] = 'El costo de la visita no coincide con un importe aplicable del catálogo.';
                }
                $total += $costo ?? 0;
                $totalConocido = $totalConocido && $costo !== null;

                $inicio = ReglasPlanificacion::minutos($item['hora_inicio'] ?? null);
                $fin = ReglasPlanificacion::minutos($item['hora_fin'] ?? null);
                if ($inicio === null || $fin === null || $inicio >= $fin) {
                    $errores["$campo.hora_fin"] = 'La visita debe tener un intervalo horario válido.';

                    continue;
                }

                $horario = $entidad['horarios'][self::DIAS[$fecha->dayOfWeek]] ?? [];
                $abierto = ReglasPlanificacion::minutos($horario['abre'] ?? null);
                $cerrado = ReglasPlanificacion::minutos($horario['cierra'] ?? null);
                if (($tipo === 'actividad' && ($entidad['horarios_configurados'] ?? false) !== true)
                    || $abierto === null || $cerrado === null
                    || $inicio < max($jornada[0], $abierto) || $fin > min($jornada[1], $cerrado)) {
                    $errores["$campo.hora_inicio"] = 'La visita debe caber en la jornada y en el horario confirmado del lugar.';
                }

                $duracion = filter_var($entidad['duracion_estimada_min'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                    ?: $reglas['duracion_predeterminada_min'];
                if ($fin - $inicio !== $duracion) {
                    $errores["$campo.hora_fin"] = 'La duración de la visita no coincide con la del catálogo o la duración predeterminada.';
                }

                if ($anterior !== null) {
                    $tramo = $desplazamientos->estimar($anterior, $entidad);
                    $minutos = $tramo['tiempo_a_pie_estimado_min'];
                    $reserva = max($reglas['separacion_visitas_min'], $minutos ?? 0);
                    $hayTrasladosDesconocidos = $hayTrasladosDesconocidos || $minutos === null;
                    $dia['desplazamientos'][] = ['desde_visita' => $posicion, 'hasta_visita' => $posicion + 1]
                        + $tramo + ['minutos_reservados' => $reserva];
                    if ($inicio < $finAnterior) {
                        $errores["$campo.solapamiento"] = 'La visita se solapa con una visita anterior.';
                    } elseif ($inicio - $finAnterior < $reserva) {
                        $errores["$campo.desplazamiento"] = 'El tiempo entre visitas es insuficiente para el desplazamiento.';
                    }
                }
                $anterior = $entidad;
                $finAnterior = $fin;
            }
        }
        unset($dia);

        if (($propuesta['presupuesto_maximo_aplicado'] ?? null) !== ReglasPlanificacion::importe($presupuesto)
            || ($presupuesto !== null && (! $totalConocido || $total > $presupuesto))) {
            $errores['presupuesto_maximo'] = 'La propuesta no respeta el presupuesto máximo de la solicitud.';
        }
        if (($propuesta['costo_total_estimado'] ?? null) !== ReglasPlanificacion::importe($totalConocido ? $total : null)) {
            $errores['costo_total_estimado'] = 'El total no coincide con los costos del catálogo.';
        }
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
        if ($hayTrasladosDesconocidos && ! in_array('DESPLAZAMIENTO_NO_VERIFICABLE', array_column($propuesta['advertencias'], 'codigo'), true)) {
            $propuesta['advertencias'][] = [
                'codigo' => 'DESPLAZAMIENTO_NO_VERIFICABLE', 'restriccion' => 'desplazamiento', 'estado' => 'no_verificable',
                'mensaje' => 'Faltan coordenadas válidas para estimar el tiempo de uno o más desplazamientos.',
            ];
        }

        return $propuesta;
    }
}
