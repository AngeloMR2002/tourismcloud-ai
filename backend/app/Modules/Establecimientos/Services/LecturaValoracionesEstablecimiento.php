<?php

namespace App\Modules\Establecimientos\Services;

use App\Modules\Valoraciones\Services\LecturaValoracionesCatalogo;
use Illuminate\Support\Collection;

class LecturaValoracionesEstablecimiento
{
    public function __construct(private readonly LecturaValoracionesCatalogo $lectura) {}

    public function resumir(Collection $modelos): void
    {
        $this->lectura->resumir($modelos, 'establecimiento');
    }

    public function detalle(VistaEstablecimientoCatalogo $modelo, ?int $usuario): void
    {
        $this->lectura->detalle($modelo, 'establecimiento', $usuario);
    }
}
