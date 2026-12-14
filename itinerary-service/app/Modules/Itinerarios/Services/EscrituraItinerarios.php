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
        private readonly EscrituraItems $items,
    ) {}

    public function aceptarPropuesta(array $datos, IdentidadVerificada $identidad): Itinerario
    {
        $dias = $datos['dias'];
        $inicio = CarbonImmutable::parse($dias[0]['fecha'], 'UTC');
        foreach ($dias as $indice => $dia) {
            if ($dia['fecha'] !== $inicio->addDays($indice)->toDateString()) {
                throw ValidationException::withMessages(["dias.$indice.fecha" => 'Las fechas de la propuesta deben ser consecutivas.']);
            }
        }

        return DB::transaction(function () use ($datos, $identidad, $dias, $inicio): Itinerario {
            $existente = Itinerario::query()->where('turista_id', $identidad->identificador)
                ->where('propuesta_id', $datos['propuesta_id'])->first();
            if ($existente !== null) {
                return $existente;
            }

            $itinerario = $this->crear([
                'destino_id' => $datos['destino_id'],
                'nombre' => $datos['nombre'],
                'presupuesto_total' => $datos['presupuesto_maximo_aplicado'],
                'fecha_inicio' => $inicio->toDateString(),
                'dias' => count($dias),
                'componer_automaticamente' => false,
            ], $identidad, $datos['propuesta_id']);

            if ($itinerario->wasRecentlyCreated) {
                foreach ($itinerario->diasItinerario()->get() as $indice => $dia) {
                    foreach ($dias[$indice]['items'] as $posicion => $item) {
                        try {
                            $this->items->guardar($itinerario, $item + ['itinerario_dia_id' => $dia->id], $identidad, desdePropuesta: true);
                        } catch (ValidationException $error) {
                            $errores = [];
                            foreach ($error->errors() as $campo => $mensajes) {
                                $errores["dias.$indice.items.$posicion.$campo"] = $mensajes;
                            }

                            throw ValidationException::withMessages($errores);
                        }
                    }
                }
            }

            return $itinerario;
        }, 3);
    }

    public function crear(array $datos, IdentidadVerificada $identidad, ?string $propuestaId = null): Itinerario
    {
        $destino = (string) (int) $datos['destino_id'];
        $fecha = isset($datos['fecha_inicio']) ? CarbonImmutable::parse($datos['fecha_inicio']) : null;
        if ($fecha !== null && $fecha->addDays($datos['dias'] - 1)->year > 9999) {
            throw ValidationException::withMessages(['fecha_inicio' => 'Las fechas del itinerario deben estar dentro del calendario admitido.']);
        }

        $organizacion = $this->catalogo->empresaDelDestinoActivo($destino, $identidad);
        if ($organizacion === null) {
            throw ValidationException::withMessages(['destino_id' => 'El destino no está disponible.']);
        }

        $componer = $datos['componer_automaticamente'] ?? true;
        $candidatos = $componer ? $this->catalogo->atractivos($destino, $identidad) : collect();

        return DB::transaction(function () use ($datos, $identidad, $destino, $organizacion, $fecha, $componer, $candidatos, $propuestaId): Itinerario {
            $preferencia = PreferenciaTurista::query()->where('turista_id', $identidad->identificador)->sharedLock()->first();
            $atributos = [
                'turista_id' => $identidad->identificador,
                'organizacion_id' => $organizacion,
                'destino_id' => $destino,
                'preferencia_id' => $preferencia?->id,
                'nombre' => $datos['nombre'],
                'descripcion' => $datos['descripcion'] ?? null,
                'presupuesto_total' => $propuestaId === null
                    ? ($datos['presupuesto_total'] ?? $preferencia?->presupuesto_max)
                    : $datos['presupuesto_total'],
                'dias' => $datos['dias'],
                'estado' => $propuestaId === null ? 'generado' : 'guardado',
            ];
            $itinerario = $propuestaId === null
                ? Itinerario::create($atributos)
                : Itinerario::query()->createOrFirst(['turista_id' => $identidad->identificador, 'propuesta_id' => $propuestaId], $atributos);

            if (! $itinerario->wasRecentlyCreated) {
                return $itinerario;
            }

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
