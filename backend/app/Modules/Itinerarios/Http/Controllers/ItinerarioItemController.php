<?php

namespace App\Modules\Itinerarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Itinerarios\Services\ItinerariosRemotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ItinerarioItemController extends Controller
{
    public function __construct(private ItinerariosRemotos $remotos) {}

    public function store(Request $request, string $itinerario): RedirectResponse
    {
        $datos = $this->datosRemotos($request);
        $entidad = $request->input('entidad');
        if (is_string($entidad) && str_contains($entidad, ':')) {
            [$datos['entidad_tipo'], $datos['entidad_id']] = explode(':', $entidad, 2);
        } else {
            $datos += $request->only(['entidad_tipo', 'entidad_id']);
        }
        $this->remotos->guardarItem($itinerario, null, $datos);

        return redirect()->route('itinerarios.show', $itinerario)->with('exito', __('modules.visit_added'));
    }

    public function update(Request $request, string $itinerario, string $item): RedirectResponse
    {
        $this->remotos->guardarItem($itinerario, $item, $this->datosRemotos($request));

        return redirect()->route('itinerarios.show', $itinerario)->with('exito', __('modules.visit_updated'));
    }

    public function destroy(string $itinerario, string $item): RedirectResponse
    {
        $this->remotos->eliminarItem($itinerario, $item);

        return redirect()->route('itinerarios.show', $itinerario)->with('exito', __('modules.visit_removed'));
    }

    private function datosRemotos(Request $request): array
    {
        return $request->only(['itinerario_dia_id', 'hora_inicio', 'hora_fin', 'costo_estimado']);
    }
}
