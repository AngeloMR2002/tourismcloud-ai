<?php

namespace App\Modules\Atractivos\Http\Requests;

class FiltroOperadorAtractivoRequest extends FiltroAtractivoRequest
{
    public function rules(): array
    {
        return array_intersect_key(parent::rules(), array_flip(['destino_id', 'busqueda', 'page']));
    }
}
