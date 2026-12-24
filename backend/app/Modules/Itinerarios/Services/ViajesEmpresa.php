<?php

namespace App\Modules\Itinerarios\Services;

use App\Services\ClienteItinerary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Viajes enviados por los turistas a la empresa del personal. itinerary-service limita el alcance:
 * el administrador ve toda su empresa y el operador solo los destinos que tiene asignados.
 */
class ViajesEmpresa
{
    private const RUTA = '/api/empresa/itinerarios';

    /** Las fechas de viaje son días calendario de Perú, igual que en itinerary-service. */
    public const ZONA_HORARIA = 'America/Lima';

    public function __construct(private readonly ClienteItinerary $cliente, private readonly ItinerariosRemotos $remotos) {}

    /** @return array{viajes: Collection<int, VistaItinerario>, limiteAlcanzado: bool} */
    public function calendario(string $desde, string $hasta, bool $conVisitas = false): array
    {
        $consulta = http_build_query(['desde' => $desde, 'hasta' => $hasta] + ($conVisitas ? ['con_visitas' => 1] : []), '', '&', PHP_QUERY_RFC3986);
        $respuesta = $this->cliente->enviar('GET', self::RUTA.'/calendario?'.$consulta);
        abort_unless(is_array($respuesta['data'] ?? null), 502);

        return [
            'viajes' => collect($respuesta['data'])->map($this->remotos->convertir(...)),
            'limiteAlcanzado' => (bool) ($respuesta['meta']['limite_alcanzado'] ?? false),
        ];
    }

    public static function hoy(): CarbonImmutable
    {
        return CarbonImmutable::now(self::ZONA_HORARIA)->startOfDay();
    }

    /**
     * Viajes confirmados que transcurren en los próximos 7 días (incluye los que ya empezaron).
     *
     * @return array{viajes: Collection<int, VistaItinerario>, pendientes: int}
     */
    public function proximos(): array
    {
        $hoy = self::hoy();
        $viajes = $this->calendario($hoy->toDateString(), $hoy->addDays(6)->toDateString())['viajes']
            ->where('estado', 'confirmado')->sortBy(fn (VistaItinerario $viaje) => $viaje->envio->fecha_inicio)->values();

        return ['viajes' => $viajes, 'pendientes' => $viajes->filter(fn (VistaItinerario $viaje) => $viaje->envio->atendido_at === null)->count()];
    }

    public function detalle(string $id): VistaItinerario
    {
        return $this->remotos->convertir($this->cliente->enviar('GET', self::RUTA.'/'.$id)['data']);
    }

    public function atender(string $id): VistaItinerario
    {
        return $this->remotos->convertir($this->cliente->enviar('PATCH', self::RUTA.'/'.$id.'/atendido', [])['data']);
    }

    public function cancelar(string $id, string $motivo): VistaItinerario
    {
        return $this->remotos->convertir($this->cliente->enviar('PATCH', self::RUTA.'/'.$id.'/cancelacion', ['motivo' => $motivo])['data']);
    }
}
