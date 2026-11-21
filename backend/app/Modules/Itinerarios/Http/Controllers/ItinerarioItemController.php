<?php

namespace App\Modules\Itinerarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Itinerarios\Http\Requests\ItinerarioItemRequest;
use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Itinerarios\Models\ItinerarioItem;
use App\Modules\Itinerarios\Services\ItinerarioItemService;
use App\Modules\Itinerarios\Services\ItinerariosRemotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ItinerarioItemController extends Controller
{
    public function __construct(private ItinerarioItemService $servicio, private ItinerariosRemotos $remotos) {}

    public function store(Request $request, string $itinerario): RedirectResponse
    {
        if (config('itinerary.itinerarios_remotos')) {
            $datos = $this->datosRemotos($request);
            $entidad = $request->input('entidad');
            if (is_string($entidad) && str_contains($entidad, ':')) {
                [$datos['entidad_tipo'], $datos['entidad_id']] = explode(':', $entidad, 2);
            } else {
                $datos += $request->only(['entidad_tipo', 'entidad_id']);
            }
            $this->remotos->guardarItem($itinerario, null, $datos);
        } else {
            $modelo = Itinerario::findOrFail($itinerario);
            $request->route()->setParameter('itinerario', $modelo);
            $formulario = app(ItinerarioItemRequest::class);
            $dia = $modelo->diasItinerario()->findOrFail($formulario->integer('itinerario_dia_id'));
            $this->servicio->agregar($dia, $formulario->datosItem());
        }

        return redirect()->route('itinerarios.show', $itinerario)->with('exito', __('modules.visit_added'));
    }

    public function update(Request $request, string $itinerario, string $item): RedirectResponse
    {
        if (config('itinerary.itinerarios_remotos')) {
            $this->remotos->guardarItem($itinerario, $item, $this->datosRemotos($request));
        } else {
            $modelo = Itinerario::findOrFail($itinerario);
            $visita = ItinerarioItem::findOrFail($item);
            $request->route()->setParameter('itinerario', $modelo);
            $request->route()->setParameter('item', $visita);
            $formulario = app(ItinerarioItemRequest::class);
            $dia = $modelo->diasItinerario()->findOrFail($formulario->integer('itinerario_dia_id'));
            $this->servicio->actualizar($visita, $dia, $formulario->datosItem());
        }

        return redirect()->route('itinerarios.show', $itinerario)->with('exito', __('modules.visit_updated'));
    }

    public function destroy(Request $request, string $itinerario, string $item): RedirectResponse
    {
        if (config('itinerary.itinerarios_remotos')) {
            $this->remotos->eliminarItem($itinerario, $item);
        } else {
            $modelo = Itinerario::findOrFail($itinerario);
            $visita = ItinerarioItem::findOrFail($item);
            abort_unless($modelo->turista_id === $request->user()->id && $visita->dia->itinerario_id === $modelo->id, 403);
            $this->servicio->quitar($visita);
        }

        return redirect()->route('itinerarios.show', $itinerario)->with('exito', __('modules.visit_removed'));
    }

    private function datosRemotos(Request $request): array
    {
        return $request->only(['itinerario_dia_id', 'hora_inicio', 'hora_fin', 'costo_estimado']);
    }
}
