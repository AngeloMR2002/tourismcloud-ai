<?php

namespace App\Modules\Itinerarios\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Itinerarios\Models\ItinerarioDia;
use App\Modules\Itinerarios\Models\ItinerarioItem;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EscrituraItems
{
    private const DIAS = ['domingo', 'lunes', 'martes', 'miercoles', 'jueves', 'viernes', 'sabado'];

    public function __construct(private readonly CatalogoItinerarios $catalogo) {}

    public function obtener(string $id, Itinerario $itinerario): ItinerarioItem
    {
        abort_if(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false, 404);

        // Un ítem de otro itinerario responde igual que uno inexistente.
        return ItinerarioItem::query()->with('dia')
            ->whereHas('dia', fn ($consulta) => $consulta->where('itinerario_id', $itinerario->id))
            ->findOrFail($id);
    }

    public function guardar(Itinerario $itinerario, array $datos, IdentidadVerificada $identidad, ?ItinerarioItem $item = null, bool $desdePropuesta = false): ItinerarioItem
    {
        $this->verificarEstado($itinerario);
        $this->dia($itinerario, (string) $datos['itinerario_dia_id']);
        $tipo = $item?->entidad_tipo ?? $datos['entidad_tipo'];
        $entidadId = (string) (int) ($item?->entidad_id ?? $datos['entidad_id']);
        $entidad = $this->catalogo->entidad($tipo, $entidadId, (string) $itinerario->destino_id, $identidad);

        if ($entidad === null) {
            throw ValidationException::withMessages(['entidad_id' => 'La entidad no está disponible en este destino.']);
        }

        if ($desdePropuesta && $tipo === 'actividad' && ! ($entidad['horarios_configurados'] ?? false)) {
            throw ValidationException::withMessages(['hora_inicio' => 'La actividad no tiene un horario de atención confirmado.']);
        }

        if ($desdePropuesta && $entidad['precio'] === null && ! isset($datos['costo_estimado'])) {
            throw ValidationException::withMessages(['costo_estimado' => 'La visita no tiene un costo estimado que se pueda guardar.']);
        }

        return DB::transaction(function () use ($itinerario, $datos, $item, $tipo, $entidadId, $entidad): ItinerarioItem {
            $itinerario = Itinerario::query()->lockForUpdate()->findOrFail($itinerario->id);
            $this->verificarEstado($itinerario);

            $item = $item === null ? null : $this->obtener((string) $item->id, $itinerario);
            $dia = $this->dia($itinerario, (string) $datos['itinerario_dia_id']);
            $inicio = $datos['hora_inicio'];
            $fin = $datos['hora_fin'];
            $costo = $entidad['precio'] ?? (string) BigDecimal::of($datos['costo_estimado'] ?? 0)->toScale(2);
            $errores = [];

            if ($dia->items()->when($item, fn ($query) => $query->whereKeyNot($item->id))
                ->where('hora_inicio', '<', $fin)->where('hora_fin', '>', $inicio)->exists()) {
                $errores['hora_inicio'][] = 'El horario se solapa con otra visita del día.';
            }

            if ($mensaje = $this->errorHorario($dia, $entidad['horarios'], $inicio, $fin, $entidad['horarios_configurados'] ?? false)) {
                $errores['hora_inicio'][] = $mensaje;
            }

            if ($itinerario->presupuesto_total !== null) {
                $total = $itinerario->items()->when($item, fn ($query) => $query->whereKeyNot($item->id))->sum('itinerario_items.costo_estimado');
                if (BigDecimal::of((string) $total)->plus($costo)->isGreaterThan($itinerario->presupuesto_total)) {
                    $errores['costo_estimado'][] = 'La visita supera el presupuesto del itinerario.';
                }
            }

            if ($errores !== []) {
                throw ValidationException::withMessages($errores);
            }

            $diaOriginal = $item?->dia;
            $item ??= new ItinerarioItem(['entidad_tipo' => $tipo, 'entidad_id' => $entidadId, 'orden' => 1]);
            $item->fill([
                'itinerario_dia_id' => $dia->id,
                'hora_inicio' => $inicio,
                'hora_fin' => $fin,
                'costo_estimado' => $costo,
            ])->save();

            $this->reordenar($dia);
            if ($diaOriginal !== null && $diaOriginal->isNot($dia)) {
                $this->reordenar($diaOriginal);
            }

            return $item->refresh();
        }, 3);
    }

    public function eliminar(Itinerario $itinerario, string $id): void
    {
        DB::transaction(function () use ($itinerario, $id): void {
            $itinerario = Itinerario::query()->lockForUpdate()->findOrFail($itinerario->id);
            $item = $this->obtener($id, $itinerario);
            $dia = $item->dia;
            $item->delete();
            $this->reordenar($dia);
        }, 3);
    }

    private function dia(Itinerario $itinerario, string $id): ItinerarioDia
    {
        return $itinerario->diasItinerario()->find($id)
            ?? throw ValidationException::withMessages(['itinerario_dia_id' => 'El día no pertenece al itinerario.']);
    }

    private function verificarEstado(Itinerario $itinerario): void
    {
        if (! in_array($itinerario->estado, Itinerario::ESTADOS_EDITABLES, true)) {
            throw ValidationException::withMessages(['itinerario' => 'El estado del itinerario impide agregar o editar visitas.']);
        }
    }

    private function errorHorario(ItinerarioDia $dia, array $horarios, string $inicio, string $fin, bool $horariosConfigurados): ?string
    {
        if ($dia->fecha === null || ($horarios === [] && ! $horariosConfigurados)) {
            return null;
        }

        $horario = $horarios[self::DIAS[$dia->fecha->dayOfWeek]] ?? null;
        if ($horario === null) {
            return 'La entidad está cerrada ese día.';
        }

        if ($horariosConfigurados) {
            $formato = '/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/';
            if (! is_array($horario) || ! is_string($horario['abre'] ?? null) || ! is_string($horario['cierra'] ?? null)
                || ! preg_match($formato, $horario['abre']) || ! preg_match($formato, $horario['cierra']) || $horario['abre'] >= $horario['cierra']) {
                return 'La actividad no tiene un horario de atención válido para ese día.';
            }
        }

        return $inicio < $horario['abre'] || $fin > $horario['cierra']
            ? 'La visita queda fuera del horario de atención.'
            : null;
    }

    private function reordenar(ItinerarioDia $dia): void
    {
        $dia->items()->reorder()->orderBy('hora_inicio')->orderBy('id')->get()
            ->each(fn (ItinerarioItem $item, int $indice) => $item->update(['orden' => $indice + 1]));
    }
}
