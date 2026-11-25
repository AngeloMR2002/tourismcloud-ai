<?php

namespace App\Modules\Dashboard\Http\Controllers;

use App\Http\Controllers\Controller;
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
        $resumen = $remotos->resumen($esAdministrador);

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
}
