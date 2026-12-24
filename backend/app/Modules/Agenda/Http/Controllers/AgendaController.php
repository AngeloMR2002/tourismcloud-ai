<?php

namespace App\Modules\Agenda\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Itinerarios\Services\ItinerariosRemotos;
use App\Services\CatalogoRemoto;
use Illuminate\View\View;

class AgendaController extends Controller
{
    public function index(ItinerariosRemotos $remotos): View
    {
        $agenda = $remotos->agenda();
        app(CatalogoRemoto::class)->destinosDe($agenda['itinerarios']->getCollection());

        return view('agenda::index', $agenda);
    }
}
