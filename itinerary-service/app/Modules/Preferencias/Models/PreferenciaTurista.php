<?php

namespace App\Modules\Preferencias\Models;

use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Preferencias de turistas que planificaron con la empresa. Sin empresa
     * (administrador de plataforma) no se aplica ningún filtro.
     */
    public function scopeDeEmpresa(Builder $consulta, ?string $organizacion): void
    {
        if ($organizacion === null) {
            return;
        }

        $consulta->whereExists(fn ($itinerarios) => $itinerarios->selectRaw('1')->from('itinerarios')
            ->whereColumn('itinerarios.preferencia_id', 'preferencias_turista.id')
            ->where('itinerarios.organizacion_id', $organizacion));
    }
}
