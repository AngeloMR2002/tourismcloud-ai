<?php

namespace App\Modules\Preferencias\Models;

use Illuminate\Database\Eloquent\Model;

class PreferenciaTurista extends Model
{
    protected $table = 'preferencias_turista';

    protected $fillable = [
        'turista_id',
        'presupuesto_max',
        'dias_disponibles',
        'hora_inicio_preferida',
        'hora_fin_preferida',
    ];

    protected function casts(): array
    {
        return ['presupuesto_max' => 'decimal:2', 'dias_disponibles' => 'integer'];
    }
}
