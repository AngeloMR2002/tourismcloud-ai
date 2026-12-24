<?php

namespace App\Modules\GeneracionItinerarios\Services;

final class DesplazamientosItinerario
{
    private const VELOCIDAD_KM_H = 4;

    private array $paradas = [];

    private array $tramos = [];

    public function __construct(array $rutas)
    {
        foreach ($rutas as $ruta) {
            $paradas = $ruta['paradas'] ?? [];
            usort($paradas, static fn (array $a, array $b): int => $a['orden'] <=> $b['orden']);
            $anterior = null;
            foreach ($paradas as $parada) {
                $id = (string) $parada['atractivo_id'];
                $this->paradas[$id] ??= $this->coordenadas($parada['atractivo'] ?? []);
                if ($anterior !== null) {
                    $distancia = $ruta['distancia_km'] ?? null;
                    $this->tramos[$anterior][$id][] = [
                        'ruta_id' => (string) $ruta['id'],
                        'distancia_tramo_registrada_km' => count($paradas) === 2 && is_numeric($distancia)
                            && is_finite((float) $distancia) && $distancia > 0 ? (float) $distancia : null,
                    ];
                }
                $anterior = $id;
            }
        }
    }

    public function estimar(array $desde, array $hasta): array
    {
        $rutas = $desde['entidad_tipo'] === 'atractivo' && $hasta['entidad_tipo'] === 'atractivo'
            ? ($this->tramos[$desde['entidad_id']][$hasta['entidad_id']] ?? [])
            : [];
        $origen = $this->ubicacion($desde);
        $destino = $this->ubicacion($hasta);
        $distancia = null;
        if ($origen !== null && $destino !== null) {
            [$lat1, $lon1] = $origen;
            [$lat2, $lon2] = $destino;
            $a = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lon2 - $lon1) / 2) ** 2;
            $distancia = 6371 * 2 * asin(sqrt(min(1, max(0, $a))));
        }

        return [
            'distancia_linea_recta_km' => $distancia === null ? null : round($distancia, 3),
            'tiempo_a_pie_estimado_min' => $distancia === null ? null : (int) ceil($distancia * 60 / self::VELOCIDAD_KM_H),
            'rutas_registradas' => $rutas,
        ];
    }

    private function ubicacion(array $entidad): ?array
    {
        return $this->coordenadas($entidad) ?? ($entidad['entidad_tipo'] === 'atractivo'
            ? ($this->paradas[$entidad['entidad_id']] ?? null)
            : null);
    }

    private function coordenadas(array $entidad): ?array
    {
        $lat = $entidad['latitud'] ?? null;
        $lon = $entidad['longitud'] ?? null;
        if (! is_numeric($lat) || ! is_numeric($lon) || ! is_finite((float) $lat) || ! is_finite((float) $lon)
            || abs((float) $lat) > 90 || abs((float) $lon) > 180) {
            return null;
        }

        return [deg2rad((float) $lat), deg2rad((float) $lon)];
    }
}
