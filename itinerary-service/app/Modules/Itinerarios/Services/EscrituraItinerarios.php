<?php

namespace App\Modules\Itinerarios\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Preferencias\Models\PreferenciaTurista;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EscrituraItinerarios
{
    public function __construct(
        private readonly CatalogoItinerarios $catalogo,
        private readonly ComponerItinerario $compositor,
    ) {}

    public function crear(array $datos, IdentidadVerificada $identidad): Itinerario
    {
        $destino = (string) (int) $datos['destino_id'];
        $fecha = isset($datos['fecha_inicio']) ? CarbonImmutable::parse($datos['fecha_inicio']) : null;
        if ($fecha !== null && $fecha->addDays($datos['dias'] - 1)->year > 9999) {
            throw ValidationException::withMessages(['fecha_inicio' => 'Las fechas del itinerario deben estar dentro del calendario admitido.']);
        }

        if (! $this->catalogo->destinoActivo($destino, $identidad)) {
            throw ValidationException::withMessages(['destino_id' => 'El destino no está disponible.']);
        }

        $componer = $datos['componer_automaticamente'] ?? true;
        $candidatos = $componer ? $this->catalogo->atractivos($destino, $identidad) : collect();

        return DB::transaction(function () use ($datos, $identidad, $destino, $fecha, $componer, $candidatos): Itinerario {
            $preferencia = PreferenciaTurista::query()->where('turista_id', $identidad->identificador)->sharedLock()->first();
            $itinerario = Itinerario::create([
                'turista_id' => $identidad->identificador,
                'destino_id' => $destino,
                'preferencia_id' => $preferencia?->id,
                'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'] ?? null,
                'presupuesto_total' => $datos['presupuesto_total'] ?? $preferencia?->presupuesto_max,
                'dias' => $datos['dias'],
                'estado' => 'generado',
            ]);

            for ($dia = 1; $dia <= $itinerario->dias; $dia++) {
                $itinerario->diasItinerario()->create([
                    'numero_dia' => $dia,
                    'fecha' => $fecha?->addDays($dia - 1)->toDateString(),
                ]);
            }

            if ($componer) {
                $categorias = $preferencia === null ? collect() : DB::table('preferencia_categoria')
                    ->where('preferencia_id', $preferencia->id)->pluck('categoria_id')->map(fn ($id): string => (string) $id);
                $this->compositor->componer($itinerario->load('diasItinerario'), $preferencia, $candidatos, $categorias);
            }

            return $itinerario;
        }, 3);
    }
}
