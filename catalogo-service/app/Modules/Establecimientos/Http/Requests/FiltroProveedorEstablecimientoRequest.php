<?php

namespace App\Modules\Establecimientos\Http\Requests;

class FiltroProveedorEstablecimientoRequest extends FiltroEstablecimientoRequest
{
    public function rules(): array
    {
        return array_intersect_key(parent::rules(), array_flip(['destino_id', 'tipo', 'rango_precio', 'busqueda', 'page']));
    }
}
