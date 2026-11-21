<?php

namespace App\Modules\Itinerarios\Services;

use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Preferencias\Models\PreferenciaTurista;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

class ComponerItinerario
{
    public function componer(Itinerario $itinerario, ?PreferenciaTurista $preferencia, Collection $candidatos, Collection $categorias): void
    {
        $inicio = $this->minutos($preferencia?->hora_inicio_preferida ?? '09:00');
        $fin = $this->minutos($preferencia?->hora_fin_preferida ?? '18:00');
        if ($fin <= $inicio) {
            [$inicio, $fin] = [540, 1080];
        }

        $candidatos = $candidatos->sortBy('costo')->values();
        if ($categorias->isNotEmpty()) {
            $coincidencias = $candidatos->filter(fn (array $candidato): bool => collect($candidato['categorias'])
                ->contains(fn (array $categoria): bool => $categorias->containsStrict((string) $categoria['id'])));
            if ($coincidencias->isNotEmpty()) {
                $candidatos = $coincidencias->values();
            }
        }

        $restante = $itinerario->presupuesto_total === null ? null : BigDecimal::of($itinerario->presupuesto_total);
        $orden = 1;
        foreach ($itinerario->diasItinerario as $dia) {
            $minuto = $inicio;
            while ($candidatos->isNotEmpty()) {
                $atractivo = $candidatos->first();
                $duracion = $atractivo['duracion'] ?: 90;
                $costo = $atractivo['costo'];

                if ($minuto + $duracion > $fin) {
                    break;
                }

                $candidatos->shift();
                if ($restante !== null && $restante->isLessThan($costo)) {
                    continue;
                }

                $dia->items()->create([
                    'entidad_tipo' => 'atractivo',
                    'entidad_id' => $atractivo['id'],
                    'hora_inicio' => $this->hora($minuto),
                    'hora_fin' => $this->hora($minuto + $duracion),
                    'orden' => $orden++,
                    'costo_estimado' => $costo,
                ]);

                $restante = $restante?->minus($costo);
                $minuto += $duracion + 30;
            }
        }
    }

    private function minutos(string $hora): int
    {
        [$horas, $minutos] = explode(':', $hora);

        return (int) $horas * 60 + (int) $minutos;
    }

    private function hora(int $minutos): string
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }
}
