<?php

namespace App\Modules\Itinerarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Itinerarios\Services\AvisosViajes;
use App\Modules\Itinerarios\Services\ViajesEmpresa;
use App\Modules\Itinerarios\Services\VistaItinerario;
use App\Modules\Usuarios\Models\Usuario;
use App\Services\CatalogoRemoto;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Calendario de viajes que los turistas enviaron a la empresa. itinerary-service decide el alcance
 * (operador: sus destinos; administrador: toda la empresa); aquí solo se agregan nombres y correos.
 */
class CalendarioViajesController extends Controller
{
    public const ESTADOS = ['pendiente', 'atendido', 'cancelado'];

    public function __construct(private readonly ViajesEmpresa $viajes, private readonly CatalogoRemoto $catalogo) {}

    public function index(Request $request): View
    {
        $esAdministrador = $request->user()->isAdministrador();
        $filtros = $request->validate([
            'vista' => ['sometimes', 'in:mes,semana'],
            'fecha' => ['sometimes', 'date_format:Y-m-d'],
            'estado' => ['sometimes', 'nullable', 'in:'.implode(',', self::ESTADOS)],
            'destino_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:9223372036854775807'],
        ]);
        $vista = $filtros['vista'] ?? 'mes';
        $hoy = ViajesEmpresa::hoy();
        $ancla = isset($filtros['fecha']) ? CarbonImmutable::createFromFormat('!Y-m-d', $filtros['fecha'], ViajesEmpresa::ZONA_HORARIA) : $hoy;

        if ($vista === 'semana') {
            $desde = $ancla->startOfWeek(CarbonImmutable::MONDAY);
            $hasta = $desde->addDays(6);
            $anterior = $ancla->subWeek();
            $siguiente = $ancla->addWeek();
        } else {
            $desde = $ancla->startOfMonth()->startOfWeek(CarbonImmutable::MONDAY);
            $hasta = $ancla->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();
            $anterior = $ancla->startOfMonth()->subMonth();
            $siguiente = $ancla->startOfMonth()->addMonth();
        }

        $resultado = $this->viajes->calendario($desde->toDateString(), $hasta->toDateString(), $vista === 'semana');
        $viajes = $this->filtrar($resultado['viajes'], $filtros['estado'] ?? null, $esAdministrador ? ($filtros['destino_id'] ?? null) : null);
        $this->enriquecer($viajes);
        $proximos = $this->viajes->proximos();
        $this->enriquecer($proximos['viajes']);

        return view('itinerarios::calendario.index', [
            'prefijo' => $this->prefijo($request),
            'esAdministrador' => $esAdministrador,
            'vista' => $vista,
            'hoy' => $hoy,
            'ancla' => $ancla,
            'anterior' => $anterior,
            'siguiente' => $siguiente,
            'filtros' => $filtros,
            'viajes' => $viajes->sortBy(fn (VistaItinerario $viaje) => $viaje->envio->fecha_inicio)->values(),
            'semanas' => $vista === 'mes' ? $this->semanas($desde, $hasta, $viajes) : [],
            'dias' => $vista === 'semana' ? $this->diasDeSemana($desde, $viajes) : [],
            'visitas' => $vista === 'semana' ? $this->entidades($viajes) : [],
            'limiteAlcanzado' => $resultado['limiteAlcanzado'],
            'destinos' => $esAdministrador ? $this->catalogo->todos('destino') : collect(),
            'proximos' => $proximos,
        ]);
    }

    public function show(Request $request, string $viaje): View
    {
        $viaje = $this->viajes->detalle($viaje);
        $this->enriquecer(collect([$viaje]));

        return view('itinerarios::calendario.show', [
            'prefijo' => $this->prefijo($request),
            'viaje' => $viaje,
            'visitas' => $this->entidades(collect([$viaje])),
            'whatsapp' => $this->enlaceWhatsapp($viaje->envio?->contacto_telefono),
            'hoy' => ViajesEmpresa::hoy(),
        ]);
    }

    public function atender(Request $request, string $viaje): RedirectResponse
    {
        $this->viajes->atender($viaje);

        return redirect()->route($this->prefijo($request).'.calendario.show', $viaje)->with('exito', __('trips.attended_done'));
    }

    public function cancelar(Request $request, string $viaje, AvisosViajes $avisos): RedirectResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:10', 'max:500']]);
        $cancelado = $this->viajes->cancelar($viaje, trim($datos['motivo']));
        $avisos->viajeCancelado($cancelado);

        return redirect()->route($this->prefijo($request).'.calendario.show', $viaje)->with('exito', __('trips.cancelled_done'));
    }

    private function prefijo(Request $request): string
    {
        return $request->user()->isOperador() ? 'operador' : 'admin';
    }

    /** @param Collection<int, VistaItinerario> $viajes */
    private function filtrar(Collection $viajes, ?string $estado, mixed $destino): Collection
    {
        return $viajes
            ->when($destino !== null, fn (Collection $lista) => $lista->where('destino_id', (string) $destino))
            ->when($estado !== null, fn (Collection $lista) => $lista->filter(fn (VistaItinerario $viaje) => self::situacion($viaje) === $estado))
            ->values();
    }

    /** pendiente | atendido | cancelado: lo que el personal necesita ver de un viaje enviado. */
    public static function situacion(VistaItinerario $viaje): string
    {
        return match (true) {
            $viaje->estado === 'cancelado' => 'cancelado',
            $viaje->envio?->atendido_at !== null => 'atendido',
            default => 'pendiente',
        };
    }

    /** Agrega destino y turista (nombre y correo de esta base; itinerary-service solo guarda el id). */
    private function enriquecer(Collection $viajes): void
    {
        $this->catalogo->destinosDe($viajes);
        $turistas = Usuario::query()->whereIn('id', $viajes->pluck('turista_id')->unique()->all())->where('rol', 'turista')
            ->get(['id', 'nombre', 'apellido', 'email'])->keyBy(fn (Usuario $usuario) => (string) $usuario->id);
        foreach ($viajes as $viaje) {
            $viaje->setRelation('turista', $turistas->get($viaje->turista_id));
        }
    }

    /**
     * Semanas de lunes a domingo; cada viaje es una barra que ocupa sus días dentro de la semana.
     *
     * @return list<array{dias: list<CarbonImmutable>, barras: list<array{viaje: VistaItinerario, columna: int, dias: int, sigueAntes: bool, sigueDespues: bool}>}>
     */
    private function semanas(CarbonImmutable $desde, CarbonImmutable $hasta, Collection $viajes): array
    {
        $semanas = [];
        for ($inicio = $desde; $inicio <= $hasta; $inicio = $inicio->addWeek()) {
            $fin = $inicio->addDays(6);
            $barras = [];
            foreach ($viajes as $viaje) {
                $desdeViaje = CarbonImmutable::parse($viaje->envio->fecha_inicio->toDateString(), ViajesEmpresa::ZONA_HORARIA);
                $hastaViaje = CarbonImmutable::parse($viaje->envio->fecha_fin->toDateString(), ViajesEmpresa::ZONA_HORARIA);
                if ($hastaViaje < $inicio || $desdeViaje > $fin) {
                    continue;
                }
                $primero = $desdeViaje->max($inicio);
                $ultimo = $hastaViaje->min($fin);
                $barras[] = [
                    'viaje' => $viaje,
                    'columna' => (int) $inicio->diffInDays($primero) + 1,
                    'dias' => (int) $primero->diffInDays($ultimo) + 1,
                    'sigueAntes' => $desdeViaje < $inicio,
                    'sigueDespues' => $hastaViaje > $fin,
                ];
            }
            $semanas[] = ['dias' => array_map(fn (int $dia) => $inicio->addDays($dia), range(0, 6)), 'barras' => $barras];
        }

        return $semanas;
    }

    /** @return list<array{fecha: CarbonImmutable, viajes: list<array{viaje: VistaItinerario, items: Collection}>}> */
    private function diasDeSemana(CarbonImmutable $lunes, Collection $viajes): array
    {
        $dias = [];
        foreach (range(0, 6) as $desplazamiento) {
            $fecha = $lunes->addDays($desplazamiento);
            $delDia = [];
            foreach ($viajes as $viaje) {
                if ($viaje->envio->fecha_inicio->toDateString() > $fecha->toDateString() || $viaje->envio->fecha_fin->toDateString() < $fecha->toDateString()) {
                    continue;
                }
                $dia = collect($viaje->diasItinerario ?? [])->first(fn ($dia) => $dia->fecha?->toDateString() === $fecha->toDateString());
                $delDia[] = ['viaje' => $viaje, 'items' => $dia?->items ?? collect()];
            }
            $dias[] = ['fecha' => $fecha, 'viajes' => $delDia];
        }

        return $dias;
    }

    /** @return array<string, Collection> Nombres de las visitas, por tipo de entidad. */
    private function entidades(Collection $viajes): array
    {
        $items = $viajes->flatMap(fn (VistaItinerario $viaje) => collect($viaje->diasItinerario ?? [])->flatMap->items);

        return collect(['atractivo', 'actividad', 'establecimiento'])->mapWithKeys(fn (string $tipo) => [
            $tipo => $this->catalogo->porIds($tipo, $items->where('entidad_tipo', $tipo)->pluck('entidad_id')),
        ])->all();
    }

    /** Enlace de WhatsApp: solo dígitos; un celular peruano de 9 dígitos recibe el código 51. */
    private function enlaceWhatsapp(?string $telefono): ?string
    {
        $digitos = preg_replace('/\D+/', '', (string) $telefono);
        if ($digitos === '' || strlen($digitos) < 6) {
            return null;
        }
        if (strlen($digitos) === 9 && str_starts_with($digitos, '9')) {
            $digitos = '51'.$digitos;
        }

        return 'https://wa.me/'.$digitos;
    }
}
