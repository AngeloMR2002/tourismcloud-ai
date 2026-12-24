<?php

namespace App\Modules\Atractivos\Services;

use App\Modules\Valoraciones\Services\LecturaValoracionesCatalogo;
use Illuminate\Support\Collection;

class LecturaValoracionesAtractivo
{
    public function __construct(private readonly LecturaValoracionesCatalogo $lectura) {}

    public function resumir(Collection $modelos): void
    {
        $this->lectura->resumir($modelos, 'atractivo');
    }

    public function detalle(VistaAtractivoCatalogo $modelo, ?int $usuario): void
    {
        $this->lectura->detalle($modelo, 'atractivo', $usuario);
    }
}
