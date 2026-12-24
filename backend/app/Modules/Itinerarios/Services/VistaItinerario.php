<?php

namespace App\Modules\Itinerarios\Services;

use App\Services\RecursoCatalogo;

class VistaItinerario extends RecursoCatalogo
{
    public function setRelation(string $nombre, mixed $valor): void
    {
        $this->offsetSet($nombre, $valor);
    }
}
