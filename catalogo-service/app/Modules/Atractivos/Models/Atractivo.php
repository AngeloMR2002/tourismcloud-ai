<?php

namespace App\Modules\Atractivos\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use App\Modules\Destinos\Models\Destino;
use App\Modules\Valoraciones\Traits\HasValoraciones;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Atractivo extends Model
{
    use HasFactory, HasValoraciones, PerteneceAEmpresa, SoftDeletes;

    protected $table = 'atractivos';

    protected $fillable = [
        'destino_id',
        'nombre',
        'descripcion',
        'costo_entrada',
        'duracion_estimada_min',
        'latitud',
        'longitud',
        'imagen_portada',
        'estado',
    ];

    /** Sin empresa actual (consola, seeders), el recurso hereda la empresa de su destino. */
    protected function empresaPorDefecto(): int|string|null
    {
        return Destino::withoutGlobalScope('empresa')->whereKey($this->destino_id)->value('organizacion_id');
    }

    protected function casts(): array
    {
        return [
            'costo_entrada' => 'decimal:2',
            'latitud' => 'decimal:7',
            'longitud' => 'decimal:7',
            'deleted_at' => 'datetime',
        ];
    }

    /**
     * Horarios semanales desde la tabla horarios.
     */
    public function getHorariosAttribute(): array
    {
        $rows = DB::table('horarios')
            ->where('atractivo_id', $this->id)
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $diaNorm = strtolower(str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], trim((string) $row->dia)));
            $data = [
                'abre' => substr((string) $row->hora_inicio, 0, 5),
                'cierra' => substr((string) $row->hora_fin, 0, 5),
            ];
            $result[$row->dia] = $data;
            $result[$diaNorm] = $data;
        }

        return $result;
    }

    // ─── Relaciones ──────────────────────────────────────────────────────────

    /**
     * El atractivo pertenece a un destino.
     * Destino es gestionado por feature/destinos; el modelo se asume existente.
     */
    public function destino(): BelongsTo
    {
        return $this->belongsTo(Destino::class, 'destino_id');
    }

    /**
     * El atractivo puede pertenecer a múltiples categorías de interés.
     */
    public function categorias(): BelongsToMany
    {
        return $this->belongsToMany(
            CategoriaInteres::class,
            'atractivo_categoria',
            'atractivo_id',
            'categoria_id'
        );
    }

    /**
     * Imágenes adicionales del atractivo (galería).
     * Usa la relación polimórfica manual via columna entidad_tipo.
     */
    public function imagenes(): HasMany
    {
        return $this->hasMany(Imagen::class, 'entidad_id')
            ->where('entidad_tipo', 'atractivo')
            ->orderBy('orden');
    }

    // ─── Scopes ──────────────────────────────────────────────────────────────

    /** Filtra solo atractivos activos. */
    public function scopeActivos($query)
    {
        return $query->where('estado', 'activo');
    }

    /** Filtra por destino. */
    public function scopeDeDestino($query, int $destinoId)
    {
        return $query->where('destino_id', $destinoId);
    }

    /** Filtra por rango de costo de entrada. */
    public function scopeCostoEntre($query, float $min, float $max)
    {
        return $query->whereBetween('costo_entrada', [$min, $max]);
    }
}
