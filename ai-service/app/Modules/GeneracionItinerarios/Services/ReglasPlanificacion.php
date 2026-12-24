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

    /** @param  list<int>  $visitasPorDia  si se indica, el equilibrio promedia minutos y número de visitas por día */
    public static function puntuacion(array $cargas, ?float $afinidad, ?int $traslados, array $visitasPorDia = []): float
    {
        $dias = count($cargas);
        if (array_sum($cargas) === 0) {
            return 0.0;
        }

        $equilibrio = $visitasPorDia === []
            ? self::equilibrio($cargas)
            : (self::equilibrio($cargas) + self::equilibrio($visitasPorDia)) / 2;
        $pesoAfinidad = $afinidad !== null ? 50 : 0;
        $pesoTraslados = $traslados !== null ? 30 : 0;
        $desplazamiento = $traslados === null ? 0 : 1 / (1 + $traslados / (30 * $dias));

        return 100 * ($pesoAfinidad * ($afinidad ?? 0) + $pesoTraslados * $desplazamiento + 20 * $equilibrio)
            / ($pesoAfinidad + $pesoTraslados + 20);
    }

    /** 1 si todos los días cargan lo mismo; 0 si todo cae en un solo día. */
    private static function equilibrio(array $valores): float
    {
        $dias = count($valores);
        $total = array_sum($valores);
        if ($dias === 1 || $total === 0) {
            return 1.0;
        }

        $media = $total / $dias;
        $desviacion = array_sum(array_map(fn (int $valor): float => abs($valor - $media), $valores));

        return max(0, 1 - $desviacion / (2 * $total * (1 - 1 / $dias)));
    }
}
