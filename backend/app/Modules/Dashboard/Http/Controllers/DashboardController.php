<?php

namespace App\Modules\Dashboard\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Itinerarios\Services\ItinerariosRemotos;
use App\Modules\Usuarios\Models\Usuario;
use App\Services\CatalogoRemoto;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, ItinerariosRemotos $remotos): View
    {
        $esAdministrador = $request->user()->isAdministrador();
        $resumen = config('itinerary.itinerarios_remotos')
            ? $remotos->resumen($esAdministrador)
            : $this->resumenLocal($esAdministrador, (int) $request->user()->id);

        $catalogo = app(CatalogoRemoto::class);
        $destinos = $catalogo->todos('destino', ['activos' => 1]);
        $catalogo->destinosDe($resumen['itinerariosRecientes']);

        return view('dashboard::index', $resumen + [
            'esAdministrador' => $esAdministrador,
            'totalDestinos' => $destinos->count(),
            'totalUsuarios' => $esAdministrador ? Usuario::count() : null,
            'destinosActivos' => $destinos,
        ]);
    }

    private function resumenLocal(bool $esAdministrador, int $usuarioId): array
    {
        $consultaItinerarios = Itinerario::query();

        // Un turista sólo puede ver el resumen de sus propios itinerarios.
        if (! $esAdministrador) {
            $consultaItinerarios->where('turista_id', $usuarioId);
        }

        return [
            'totalItinerarios' => (clone $consultaItinerarios)->count(),
            'itinerariosRecientes' => $consultaItinerarios->latest()->limit(5)->get(),
        ];
    }
}
