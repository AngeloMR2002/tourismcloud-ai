<?php

namespace App\Modules\GeneracionItinerarios\Services;

final class ReglasPlanificacion
{
    private const JORNADAS = [
        'manana' => ['inicio' => '09:00', 'fin' => '13:00'],
        'tarde' => ['inicio' => '13:00', 'fin' => '18:00'],
        'completa' => ['inicio' => '09:00', 'fin' => '18:00'],
    ];

    public static function jornada(array $datos, ?array $preferencias, array $predeterminada): array
    {
        $jornada = self::JORNADAS[$datos['jornada_preferida'] ?? ''] ?? [
            'inicio' => $preferencias['hora_inicio_preferida'] ?? $predeterminada['inicio'],
            'fin' => $preferencias['hora_fin_preferida'] ?? $predeterminada['fin'],
        ];
        $inicio = self::minutos($jornada['inicio']);
        $fin = self::minutos($jornada['fin']);

        return $inicio !== null && $fin !== null && $inicio < $fin
            ? [$inicio, $fin]
            : [self::minutos($predeterminada['inicio']), self::minutos($predeterminada['fin'])];
    }

    public static function minutos(mixed $hora): ?int
    {
        if (! is_string($hora) || ! preg_match('/\A([01][0-9]|2[0-3]):([0-5][0-9])\z/', $hora, $partes)) {
            return null;
        }

        return (int) $partes[1] * 60 + (int) $partes[2];
    }

    public static function hora(int $minutos): string
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }

    public static function centavos(mixed $importe): ?int
    {
        if (! is_numeric($importe) || ! preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/', (string) $importe, $partes)) {
            return null;
        }

        return (int) $partes[1] * 100 + (int) str_pad($partes[2] ?? '', 2, '0');
    }

    public static function importe(?int $centavos): ?string
    {
        return $centavos === null ? null : sprintf('%d.%02d', intdiv($centavos, 100), $centavos % 100);
    }

    public static function puntuacion(array $cargas, ?float $afinidad, ?int $traslados): float
    {
        $dias = count($cargas);
        $total = array_sum($cargas);
        if ($total === 0) {
            return 0.0;
        }

        $media = $total / $dias;
        $desviacion = array_sum(array_map(fn (int $minutos): float => abs($minutos - $media), $cargas));
        $equilibrio = $dias === 1 ? 1 : max(0, 1 - $desviacion / (2 * $total * (1 - 1 / $dias)));
        $pesoAfinidad = $afinidad !== null ? 50 : 0;
        $pesoTraslados = $traslados !== null ? 30 : 0;
        $desplazamiento = $traslados === null ? 0 : 1 / (1 + $traslados / (30 * $dias));

        return 100 * ($pesoAfinidad * ($afinidad ?? 0) + $pesoTraslados * $desplazamiento + 20 * $equilibrio)
            / ($pesoAfinidad + $pesoTraslados + 20);
    }
}
