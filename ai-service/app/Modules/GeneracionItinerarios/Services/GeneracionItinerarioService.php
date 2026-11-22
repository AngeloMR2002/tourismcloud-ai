<?php

namespace App\Modules\GeneracionItinerarios\Services;

use App\Modules\SolicitudesIA\Services\SolicitudIAService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

final class GeneracionItinerarioService
{
    private const MOTOR = 'determinista';

    private const JORNADAS = [
        'manana' => ['inicio' => '09:00', 'fin' => '13:00'],
        'tarde' => ['inicio' => '13:00', 'fin' => '18:00'],
        'completa' => ['inicio' => '09:00', 'fin' => '18:00'],
    ];

    private const DIAS = ['domingo', 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];

    public function __construct(
        private readonly ContextoTuristicoService $contexto,
        private readonly RecomendadorService $recomendador,
        private readonly SolicitudIAService $solicitudes,
    ) {}

    /** Recibe los datos validados de la solicitud de generación. */
    public function generar(array $datos, Request $solicitud): array
    {
        $turista = $this->contexto->contextoTurista($solicitud);
        $this->contexto->verificarCategorias($datos['categorias_interes'] ?? []);
        $usuarioId = (int) $turista['identidad']['usuario_id'];
        $organizacionId = $turista['identidad']['organizacion_id'];
        $solicitudId = $this->solicitudes->registrar(
            $usuarioId,
            $organizacionId === null ? null : (int) $organizacionId,
            'generacion_itinerario',
            $datos,
            self::MOTOR,
        );

        try {
            $this->solicitudes->iniciarProcesamiento($solicitudId, $usuarioId);
            $catalogo = $this->contexto->obtenerCatalogo((int) $datos['destino_id']);
            $resultado = $this->componer($datos, $turista + $catalogo);
        } catch (Throwable $error) {
            try {
                $this->solicitudes->marcarFallida($solicitudId, $usuarioId, 'No se pudo generar la propuesta de itinerario.');
            } catch (Throwable $errorRegistro) {
                report($errorRegistro);
            }

            throw $error;
        }

        $this->solicitudes->completar($solicitudId, $usuarioId, $resultado, self::MOTOR);

        return [
            'solicitud_id' => $solicitudId,
            'estado' => 'completada',
            'motor' => self::MOTOR,
            'resultado' => $resultado,
        ];
    }

    /** Compone la propuesta a partir de los datos validados y una instantánea del contexto. */
    public function componer(array $datos, array $contexto): array
    {
        $fecha = CarbonImmutable::parse($datos['fecha_inicio'], 'UTC');
        $fechaFin = CarbonImmutable::parse($datos['fecha_fin'], 'UTC');
        if ($fechaFin->lessThan($fecha) || $fechaFin->greaterThan($fecha->addDays(59))) {
            throw ValidationException::withMessages(['fecha_fin' => 'El viaje debe abarcar entre 1 y 60 días.']);
        }

        $reglas = $contexto['reglas_composicion'];
        $preferencias = $contexto['preferencias'];
        [$inicioJornada, $finJornada] = $this->jornada($datos, $preferencias, $reglas['jornada_predeterminada']);
        $presupuesto = $this->centavos($datos['presupuesto_maximo'] ?? $preferencias['presupuesto_max'] ?? null);
        $restante = $presupuesto;
        $total = 0;
        $costoIncompleto = false;
        $advertencias = [];
        $candidatos = [];
        $costosNoDisponibles = false;
        $horariosNoDisponibles = false;

        foreach ($this->recomendador->seleccionar($contexto, $datos['categorias_interes'] ?? null) as $candidato) {
            if ($candidato['entidad_tipo'] === 'actividad' && ($candidato['horarios_configurados'] ?? false) !== true) {
                $horariosNoDisponibles = true;
                $advertencias[] = $this->advertencia('HORARIO_NO_PUBLICADO', 'horario_atencion', 'Se excluyó la actividad porque su disponibilidad no está confirmada.', $candidato);

                continue;
            }
            $costo = $this->centavos($candidato['costo_entrada'] ?? $candidato['costo'] ?? null);
            if ($presupuesto !== null && $costo === null) {
                $costosNoDisponibles = true;
                $advertencias[] = $this->advertencia('COSTO_NO_DISPONIBLE', 'presupuesto', 'Se excluyó el candidato porque falta su costo.', $candidato);

                continue;
            }

            $candidatos[] = [
                'entidad' => $candidato,
                'costo' => $costo,
                'duracion' => filter_var($candidato['duracion_estimada_min'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null,
            ];
        }

        $dias = [];
        $diasConVisitas = 0;
        for (; $fecha->lessThanOrEqualTo($fechaFin); $fecha = $fecha->addDay()) {
            $fechaDia = $fecha->toDateString();
            $cursor = $inicioJornada;
            $items = [];
            $motivos = $costosNoDisponibles ? ['COSTO_NO_DISPONIBLE' => true] : [];
            if ($horariosNoDisponibles) {
                $motivos['HORARIO_NO_PUBLICADO'] = true;
            }

            foreach ($candidatos as $indice => $candidato) {
                $costo = $candidato['costo'];
                if ($restante !== null && $costo > $restante) {
                    $motivos['PRESUPUESTO_INSUFICIENTE'] = true;

                    continue;
                }

                $entidad = $candidato['entidad'];
                $horarios = $entidad['horarios'] ?? [];
                $horario = $horarios[self::DIAS[$fecha->dayOfWeek]] ?? null;
                if (($horarios !== [] || $entidad['entidad_tipo'] === 'actividad') && $horario === null) {
                    $motivos['CERRADO_ESE_DIA'] = true;

                    continue;
                }

                $abre = $this->minutos($horario['abre'] ?? null);
                $cierra = $this->minutos($horario['cierra'] ?? null);
                $horarioVerificable = $abre !== null && $cierra !== null && $abre < $cierra;
                if ($entidad['entidad_tipo'] === 'actividad' && ! $horarioVerificable) {
                    $motivos['HORARIO_INCOMPATIBLE'] = true;

                    continue;
                }
                $inicio = $horarioVerificable ? max($cursor, $abre) : $cursor;
                $limite = $horarioVerificable ? min($finJornada, $cierra) : $finJornada;
                $duracion = $candidato['duracion'] ?? $reglas['duracion_predeterminada_min'];
                if ($duracion > $limite - $inicio) {
                    $motivo = $duracion > $finJornada - $cursor || ($horarioVerificable && $abre >= $finJornada)
                        ? 'FUERA_DE_JORNADA'
                        : 'HORARIO_INCOMPATIBLE';
                    $motivos[$motivo] = true;

                    continue;
                }

                $fin = $inicio + $duracion;
                $items[] = [
                    'entidad_tipo' => $entidad['entidad_tipo'],
                    'entidad_id' => $entidad['entidad_id'],
                    'hora_inicio' => $this->hora($inicio),
                    'hora_fin' => $this->hora($fin),
                    'costo_estimado' => $this->importe($costo),
                ];

                if (! $horarioVerificable) {
                    $advertencias[] = $this->advertencia('HORARIO_NO_PUBLICADO', 'horario_atencion', 'La visita no tiene un horario de atención verificable.', $entidad, $fechaDia);
                }
                if ($candidato['duracion'] === null) {
                    $advertencias[] = $this->advertencia('DURACION_ESTIMADA', 'duracion_visita', 'Se usó la duración predeterminada para la visita.', $entidad, $fechaDia);
                }
                if ($costo === null) {
                    $costoIncompleto = true;
                    $advertencias[] = $this->advertencia('COSTO_NO_DISPONIBLE', 'presupuesto', 'La visita no tiene un costo verificable.', $entidad, $fechaDia);
                } else {
                    $total += $costo;
                    $restante = $restante === null ? null : $restante - $costo;
                }

                unset($candidatos[$indice]);
                $cursor = $fin + $reglas['separacion_visitas_min'];
            }

            $dias[] = ['numero_dia' => count($dias) + 1, 'fecha' => $fechaDia, 'items' => $items];
            if ($items === []) {
                $advertencias[] = [
                    'codigo' => 'DIA_SIN_VISITAS',
                    'fecha' => $fechaDia,
                    'mensaje' => 'No se encontraron visitas viables para este día.',
                    'motivos' => $motivos === [] ? ['SIN_CANDIDATOS_DISPONIBLES'] : array_keys($motivos),
                ];
            } else {
                $diasConVisitas++;
            }
        }

        return [
            'estado_propuesta' => match ($diasConVisitas) {
                0 => 'sin_propuesta',
                count($dias) => 'completa',
                default => 'parcial',
            },
            'destino_id' => (string) $contexto['destino']['id'],
            'moneda' => 'PEN',
            'presupuesto_maximo_aplicado' => $this->importe($presupuesto),
            'costo_total_estimado' => $costoIncompleto ? null : $this->importe($total),
            'dias' => $dias,
            'advertencias' => $advertencias,
        ];
    }

    private function jornada(array $datos, ?array $preferencias, array $predeterminada): array
    {
        $jornada = self::JORNADAS[$datos['jornada_preferida'] ?? ''] ?? [
            'inicio' => $preferencias['hora_inicio_preferida'] ?? $predeterminada['inicio'],
            'fin' => $preferencias['hora_fin_preferida'] ?? $predeterminada['fin'],
        ];
        $inicio = $this->minutos($jornada['inicio']);
        $fin = $this->minutos($jornada['fin']);

        return $inicio !== null && $fin !== null && $inicio < $fin
            ? [$inicio, $fin]
            : [$this->minutos($predeterminada['inicio']), $this->minutos($predeterminada['fin'])];
    }

    private function minutos(mixed $hora): ?int
    {
        if (! is_string($hora) || ! preg_match('/\A([01][0-9]|2[0-3]):([0-5][0-9])\z/', $hora, $partes)) {
            return null;
        }

        return (int) $partes[1] * 60 + (int) $partes[2];
    }

    private function hora(int $minutos): string
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }

    private function centavos(mixed $importe): ?int
    {
        if (! is_numeric($importe) || ! preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/', (string) $importe, $partes)) {
            return null;
        }

        return (int) $partes[1] * 100 + (int) str_pad($partes[2] ?? '', 2, '0');
    }

    private function importe(?int $centavos): ?string
    {
        return $centavos === null ? null : sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100);
    }

    private function advertencia(string $codigo, string $restriccion, string $mensaje, array $entidad, ?string $fecha = null): array
    {
        return [
            'codigo' => $codigo,
            'restriccion' => $restriccion,
            'estado' => 'no_verificable',
            'mensaje' => $mensaje,
            'entidad_tipo' => $entidad['entidad_tipo'],
            'entidad_id' => $entidad['entidad_id'],
        ] + ($fecha === null ? [] : ['fecha' => $fecha]);
    }
}
