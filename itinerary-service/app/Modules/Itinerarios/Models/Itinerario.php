<?php

namespace App\Modules\Itinerarios\Models;

use App\Modules\Preferencias\Models\PreferenciaTurista;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Itinerario extends Model
{
    public const ESTADOS_EDITABLES = ['generado', 'guardado', 'activo'];

    /** Enviado a la empresa: aparece en su calendario y el turista no puede editarlo hasta retirar el envío. */
    public const CONFIRMADO = 'confirmado';

    protected $table = 'itinerarios';

    protected $fillable = ['turista_id', 'organizacion_id', 'destino_id', 'preferencia_id', 'nombre', 'descripcion', 'presupuesto_total', 'dias', 'estado', 'propuesta_id'];

    protected function casts(): array
    {
        return [
            'presupuesto_total' => 'decimal:2', 'dias' => 'integer', 'enviado_at' => 'datetime', 'atendido_at' => 'datetime',
            'fecha_inicio' => 'immutable_date', 'fecha_fin' => 'immutable_date',
        ];
    }

    public function preferencia(): BelongsTo
    {
        return $this->belongsTo(PreferenciaTurista::class, 'preferencia_id');
    }

    public function diasItinerario(): HasMany
    {
        return $this->hasMany(ItinerarioDia::class, 'itinerario_id')->orderBy('numero_dia');
    }

    public function items(): HasManyThrough
    {
        return $this->hasManyThrough(ItinerarioItem::class, ItinerarioDia::class, 'itinerario_id', 'itinerario_dia_id');
    }
}
