<?php

namespace App\Modules\Itinerarios\Services;

use App\Auth\IdentidadVerificada;
use App\Modules\Itinerarios\Models\Itinerario;
use App\Services\ConsultaCatalogo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Envío de itinerarios a la empresa de su destino y calendario de la empresa.
 *
 * El turista envía su plan («confirmado») y puede retirarlo antes de que empiece y mientras la agencia no lo atienda. El personal ve los viajes
 * enviados a su empresa: el administrador, todos; el operador, solo los de sus destinos asignados en el
 * catálogo. Un itinerario fuera de ese alcance responde igual que uno inexistente.
 */
class EnviosItinerarios
{
    /** Zona horaria de las fechas de viaje: un viaje «empieza hoy» según el día en Perú, no en UTC. */
    public const ZONA_HORARIA = 'America/Lima';

    /** Rango máximo del calendario: una vista de mes completa (seis semanas). */
    public const DIAS_MAXIMOS_CALENDARIO = 42;

    /** Con las visitas de cada día solo en rangos cortos (vista de semana). */
    public const DIAS_MAXIMOS_CON_VISITAS = 7;

    public const LIMITE_CALENDARIO = 500;

    public function __construct(
        private readonly ConsultaItinerarios $consultas,
        private readonly CatalogoItinerarios $catalogo,
        private readonly ConsultaCatalogo $consultaCatalogo,
    ) {}

    public function enviar(string $id, ?string $telefono, IdentidadVerificada $identidad): Itinerario
    {
        return DB::transaction(function () use ($id, $telefono, $identidad): Itinerario {
            $itinerario = $this->propioBloqueado($id, $identidad);
            if ($itinerario->estado === Itinerario::CONFIRMADO) {
                return $itinerario;
            }
            if (! in_array($itinerario->estado, Itinerario::ESTADOS_EDITABLES, true)) {
                throw ValidationException::withMessages(['itinerario' => 'Este itinerario ya no se puede enviar a la agencia.']);
            }

            $dias = $itinerario->diasItinerario()->withCount('items')->get();
            if ($dias->isEmpty() || $dias->contains(fn ($dia): bool => $dia->fecha === null)) {
                throw ValidationException::withMessages(['fecha_inicio' => 'Indica la fecha de inicio del viaje antes de enviarlo.']);
            }
            $inicio = CarbonImmutable::parse($dias->min('fecha'));
            if ($inicio->toDateString() < $this->hoy()) {
                throw ValidationException::withMessages(['fecha_inicio' => 'Solo se pueden enviar viajes que empiezan hoy o más adelante.']);
            }
            if ($dias->sum('items_count') === 0) {
                throw ValidationException::withMessages(['itinerario' => 'Agrega al menos una visita antes de enviar el itinerario.']);
            }
            if ($this->catalogo->empresaDelDestinoActivo((string) $itinerario->destino_id, $identidad) !== (string) $itinerario->organizacion_id) {
                throw ValidationException::withMessages(['destino_id' => 'El destino de este itinerario ya no está disponible.']);
            }

            $itinerario->forceFill([
                'estado' => Itinerario::CONFIRMADO,
                'enviado_at' => now(),
                'fecha_inicio' => $inicio->toDateString(),
                'fecha_fin' => CarbonImmutable::parse($dias->max('fecha'))->toDateString(),
                'contacto_telefono' => $telefono,
            ])->save();

            return $itinerario;
        });
    }

    public function retirar(string $id, IdentidadVerificada $identidad): Itinerario
    {
        return DB::transaction(function () use ($id, $identidad): Itinerario {
            $itinerario = $this->propioBloqueado($id, $identidad);
            if ($itinerario->estado !== Itinerario::CONFIRMADO) {
                throw ValidationException::withMessages(['itinerario' => 'Este itinerario no está enviado a la agencia.']);
            }
            if ($itinerario->fecha_inicio->toDateString() <= $this->hoy()) {
                throw ValidationException::withMessages(['itinerario' => 'El viaje ya empezó: para cambiarlo, comunícate con la agencia.']);
            }
            if ($itinerario->atendido_at !== null) {
                throw ValidationException::withMessages(['itinerario' => 'La agencia ya atendió este viaje: para cambiarlo o cancelarlo, comunícate con ella.']);
            }

            $itinerario->forceFill([
                'estado' => 'guardado', 'enviado_at' => null, 'fecha_inicio' => null, 'fecha_fin' => null,
                'contacto_telefono' => null, 'atendido_at' => null, 'atendido_por' => null,
            ])->save();

            return $itinerario;
        });
    }

    /** @return array{itinerarios: Collection<int, Itinerario>, limite_alcanzado: bool} */
    public function calendario(string $desde, string $hasta, bool $conVisitas, IdentidadVerificada $identidad): array
    {
        $itinerarios = $this->alcance($identidad)
            ->where('fecha_inicio', '<=', $hasta)->where('fecha_fin', '>=', $desde)
            ->when($conVisitas, fn (Builder $consulta) => $consulta->with('diasItinerario.items'))
            ->orderBy('fecha_inicio')->orderBy('id')->limit(self::LIMITE_CALENDARIO + 1)->get();

        return [
            'itinerarios' => $itinerarios->take(self::LIMITE_CALENDARIO)->values(),
            'limite_alcanzado' => $itinerarios->count() > self::LIMITE_CALENDARIO,
        ];
    }

    public function detalle(string $id, IdentidadVerificada $identidad): Itinerario
    {
        return $this->consultas->detalle($this->delAlcance($id, $identidad)->firstOrFail());
    }

    public function atender(string $id, IdentidadVerificada $identidad): Itinerario
    {
        return DB::transaction(function () use ($id, $identidad): Itinerario {
            $itinerario = $this->delAlcance($id, $identidad)->lockForUpdate()->firstOrFail();
            if ($itinerario->estado !== Itinerario::CONFIRMADO) {
                throw ValidationException::withMessages(['itinerario' => 'Solo se atienden viajes confirmados.']);
            }
            if ($itinerario->atendido_at === null) {
                $itinerario->forceFill(['atendido_at' => now(), 'atendido_por' => $identidad->identificador])->save();
            }

            return $itinerario;
        });
    }

    public function cancelar(string $id, string $motivo, IdentidadVerificada $identidad): Itinerario
    {
        return DB::transaction(function () use ($id, $motivo, $identidad): Itinerario {
            $itinerario = $this->delAlcance($id, $identidad)->lockForUpdate()->firstOrFail();
            if ($itinerario->estado !== Itinerario::CONFIRMADO) {
                throw ValidationException::withMessages(['itinerario' => 'Solo se cancelan viajes confirmados.']);
            }

            $itinerario->forceFill(['estado' => 'cancelado', 'motivo_cancelacion' => $motivo])->save();

            return $itinerario;
        });
    }

    public function hoy(): string
    {
        return CarbonImmutable::now(self::ZONA_HORARIA)->toDateString();
    }

    private function propioBloqueado(string $id, IdentidadVerificada $identidad): Itinerario
    {
        $this->consultas->propio($id, $identidad);

        return Itinerario::query()->lockForUpdate()->findOrFail($id);
    }

    private function delAlcance(string $id, IdentidadVerificada $identidad): Builder
    {
        abort_if(filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false, 404);

        return $this->alcance($identidad)->whereKey($id);
    }

    /** Viajes enviados a la empresa de la identidad; para el operador, solo los de sus destinos asignados. */
    private function alcance(IdentidadVerificada $identidad): Builder
    {
        abort_if($identidad->organizacion === null, 403, 'empresa_requerida');

        $consulta = Itinerario::query()->where('organizacion_id', $identidad->organizacion)
            ->whereNotNull('enviado_at')->whereIn('estado', [Itinerario::CONFIRMADO, 'cancelado']);

        if ($identidad->rol === 'operador_turistico') {
            $destinos = $this->consultaCatalogo->buscar('destino', ['asignados' => 1], $identidad)->keys()->all();
            $consulta->whereIn('destino_id', $destinos);
        }

        return $consulta;
    }
}
