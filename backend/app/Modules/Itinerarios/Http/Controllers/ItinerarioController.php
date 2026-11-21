<?php

namespace App\Modules\Itinerarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Itinerarios\Services\ItinerarioComposerService;
use App\Modules\Itinerarios\Services\ItinerariosRemotos;
use App\Modules\Preferencias\Services\PreferenciaService;
use App\Services\CatalogoRemoto;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ItinerarioController extends Controller
{
    public function __construct(
        private ItinerarioComposerService $composer,
        private CatalogoRemoto $catalogo,
        private ItinerariosRemotos $remotos,
    ) {}

    public function index(Request $request): View
    {
        if (config('itinerary.itinerarios_remotos')) {
            return $this->vistaListado($this->remotos->listar($request->only(['buscar', 'destino_id', 'page'])));
        }

        $itinerarios = Itinerario::query()
            ->where('turista_id', $request->user()->id)
            ->when($request->filled('buscar'), fn ($query) => $query->where(function ($q) use ($request) {
                $term = '%'.mb_strtolower($request->string('buscar')->trim()->toString()).'%';
                $q->whereRaw('LOWER(nombre) LIKE ?', [$term])
                    ->orWhereRaw("LOWER(COALESCE(descripcion, '')) LIKE ?", [$term]);
            }))
            ->when($request->filled('destino_id'), fn ($query) => $query->where('destino_id', $request->integer('destino_id')))
            ->latest()->paginate(9)->withQueryString();

        return $this->vistaListado($itinerarios);
    }

    private function vistaListado(LengthAwarePaginator $itinerarios): View
    {
        $this->catalogo->destinosDe($itinerarios->getCollection());

        return view('itinerarios::index', [
            'itinerarios' => $itinerarios,
            'destinos' => $this->catalogo->todos('destino', ['activos' => 1]),
        ]);
    }

    public function create(Request $request): View
    {
        $destinoInicial = $request->integer('destino_id');
        $destinoInicial = $this->catalogo->todos('destino', ['activos' => 1])->contains('id', $destinoInicial) ? $destinoInicial : null;
        $diasIniciales = min(max($request->integer('dias', 2), 1), 60);

        return view('itinerarios::create', [
            'destinos' => $this->catalogo->todos('destino', ['activos' => 1]),
            'destinoInicial' => $destinoInicial,
            'diasIniciales' => $diasIniciales,
        ]);
    }

    public function show(Request $request, string $itinerario): View
    {
        if (config('itinerary.itinerarios_remotos')) {
            $itinerario = $this->remotos->detalle($itinerario);
        } else {
            $itinerario = Itinerario::query()->findOrFail($itinerario);
            abort_unless($itinerario->turista_id === $request->user()->id, 403);
            $itinerario->load(['diasItinerario.items']);
        }
        $this->catalogo->destinosDe([$itinerario]);

        $items = $itinerario->diasItinerario->flatMap->items;
        $idsDe = fn (string $tipo) => $items->where('entidad_tipo', $tipo)->pluck('entidad_id');

        $entidades = [
            'atractivo' => $this->catalogo->porIds('atractivo', $idsDe('atractivo')),
            'actividad' => $this->catalogo->porIds('actividad', $idsDe('actividad')),
            'establecimiento' => $this->catalogo->porIds('establecimiento', $idsDe('establecimiento')),
        ];

        $catalogo = [
            'atractivo' => $this->catalogo->todos('atractivo', ['activos' => 1, 'destino_id' => $itinerario->destino_id]),
            'actividad' => $this->catalogo->todos('actividad', ['activos' => 1, 'destino_id' => $itinerario->destino_id]),
            'establecimiento' => $this->catalogo->todos('establecimiento', ['activos' => 1, 'destino_id' => $itinerario->destino_id]),
        ];

        $costoTotal = (float) ($itinerario->costo_total_estimado ?? $items->sum('costo_estimado'));

        return view('itinerarios::show', compact('itinerario', 'entidades', 'catalogo', 'costoTotal'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'destino_id' => ['required', 'integer', 'min:1', 'max:9223372036854775807'],
            'nombre' => ['required', 'string', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:5000'],
            'presupuesto_total' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'dias' => ['required', 'integer', 'min:1', 'max:60'],
            'fecha_inicio' => ['nullable', 'date'],
        ]);
        if (config('itinerary.itinerarios_remotos')) {
            $data['componer_automaticamente'] = $request->boolean('componer_automaticamente', true);
            $this->remotos->crear($data);

            return redirect()->route('itinerarios.index')->with('exito', __('modules.itinerary_created'));
        }

        abort_unless($this->catalogo->porIds('destino', [$data['destino_id']], ['activos' => 1])->isNotEmpty(), 422, __('modules.destination_not_available'));
        $fechaInicio = $data['fecha_inicio'] ?? null;
        unset($data['fecha_inicio']);

        $preferencia = app(PreferenciaService::class)->obtenerDelTurista((int) $request->user()->id);
        // Si el turista no indica presupuesto, se usa el de su preferencia registrada en vez de forzar S/ 0,
        // que dejaría el itinerario sin presupuesto real y vaciaría la composición de visitas.
        $presupuestoTotal = $data['presupuesto_total'] ?? $preferencia?->presupuesto_max;

        DB::transaction(function () use ($request, $data, $fechaInicio, $preferencia, $presupuestoTotal): void {
            $itinerario = Itinerario::create($data + [
                'turista_id' => $request->user()->id,
                'preferencia_id' => $preferencia?->id,
                'presupuesto_total' => $presupuestoTotal,
                'estado' => 'generado',
            ]);
            for ($dia = 1; $dia <= $data['dias']; $dia++) {
                $itinerario->diasItinerario()->create([
                    'numero_dia' => $dia,
                    'fecha' => $fechaInicio ? Carbon::parse($fechaInicio)->addDays($dia - 1)->toDateString() : null,
                ]);
            }

            // La composición automática ahora es opcional: el turista puede crear el itinerario vacío y elegir sus visitas.
            if ($request->boolean('componer_automaticamente', true)) {
                $itinerario->load('diasItinerario');
                $this->composer->componer($itinerario, $preferencia);
            }
        });

        return redirect()->route('itinerarios.index')->with('exito', __('modules.itinerary_created'));
    }

    public function destroy(Request $request, string $itinerario): RedirectResponse
    {
        if (config('itinerary.itinerarios_remotos')) {
            $this->remotos->eliminar($itinerario);
        } else {
            $itinerario = Itinerario::query()->findOrFail($itinerario);
            abort_unless($itinerario->turista_id === $request->user()->id, 403);
            $itinerario->delete();
        }

        return redirect()->route('itinerarios.index')->with('exito', __('modules.itinerary_deleted'));
    }
}
