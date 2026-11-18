<?php

namespace App\Modules\Dashboard\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Itinerarios\Models\Itinerario;
use App\Modules\Usuarios\Models\Usuario;
use App\Services\CatalogoRemoto;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $esAdministrador = $request->user()->isAdministrador();
        $consultaItinerarios = Itinerario::query();

        // Un turista sólo puede ver el resumen de sus propios itinerarios.
        if (! $esAdministrador) {
            $consultaItinerarios->where('turista_id', $request->user()->id);
        }

        $catalogo = app(CatalogoRemoto::class);
        $destinos = $catalogo->todos('destino', ['activos' => 1]);
        $recientes = $consultaItinerarios->latest()->limit(5)->get();
        $catalogo->destinosDe($recientes);

        return view('dashboard::index', [
            'esAdministrador' => $esAdministrador,
            'totalItinerarios' => (clone $consultaItinerarios)->count(),
            'totalDestinos' => $destinos->count(),
            'totalUsuarios' => $esAdministrador ? Usuario::count() : null,
            'itinerariosRecientes' => $recientes,
            'destinosActivos' => $destinos,
        ]);
    }
}
