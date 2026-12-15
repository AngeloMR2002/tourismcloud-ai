<?php

namespace App\Modules\Itinerarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Itinerarios\Services\AvisosViajes;
use App\Modules\Itinerarios\Services\ItinerariosRemotos;
use App\Services\CatalogoRemoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ItinerarioController extends Controller
{
    public function __construct(
        private CatalogoRemoto $catalogo,
        private ItinerariosRemotos $remotos,
    ) {}

    public function index(Request $request): View
    {
        $itinerarios = $this->remotos->listar($request->only(['buscar', 'destino_id', 'page']));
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

    public function show(string $itinerario): View
    {
        $itinerario = $this->remotos->detalle($itinerario);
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
        $data['componer_automaticamente'] = $request->boolean('componer_automaticamente', true);
        $this->remotos->crear($data);

        return redirect()->route('itinerarios.index')->with('exito', __('modules.itinerary_created'));
    }

    /**
     * Envía el plan a la agencia. El turista acepta que la agencia vea su nombre, su correo y el plan;
     * esos datos salen de esta base y nunca viajan a itinerary-service.
     */
    public function enviar(Request $request, string $itinerario, AvisosViajes $avisos): RedirectResponse
    {
        $datos = $request->validate([
            'consentimiento' => ['accepted'],
            'contacto_telefono' => ['nullable', 'string', 'max:20', 'regex:/\A\+?[0-9][0-9 ()-]{5,18}\z/'],
        ]);
        $telefono = isset($datos['contacto_telefono']) ? preg_replace('/\s+/', ' ', trim($datos['contacto_telefono'])) : null;

        // Un segundo envío no repite el aviso al personal.
        $yaEnviado = $this->remotos->detalle($itinerario)->estado === 'confirmado';
        $viaje = $this->remotos->enviarAgencia($itinerario, $telefono);
        if (! $yaEnviado) {
            $avisos->viajeEnviado($viaje, $request->user());
        }

        return redirect()->route('itinerarios.show', $itinerario)->with('exito', __('trips.sent'));
    }

    public function retirar(string $itinerario): RedirectResponse
    {
        $this->remotos->retirarEnvio($itinerario);

        return redirect()->route('itinerarios.show', $itinerario)->with('exito', __('trips.withdrawn'));
    }

    public function destroy(string $itinerario): RedirectResponse
    {
        $this->remotos->eliminar($itinerario);

        return redirect()->route('itinerarios.index')->with('exito', __('modules.itinerary_deleted'));
    }
}
