<?php

namespace App\Modules\Usuarios\Models;

use Database\Factories\OrganizacionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Empresa de turismo que usa la plataforma; su personal pertenece a ella. */
class Organizacion extends Model
{
    /** @use HasFactory<OrganizacionFactory> */
    use HasFactory;

    protected $table = 'organizaciones';

    protected $fillable = [
        'nombre',
        'tipo',
        'descripcion',
        'estado',
    ];

    public const array TIPOS = ['agencia_viajes', 'operador_turistico', 'proveedor_servicios'];

    /** @return HasMany<Usuario, $this> */
    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class, 'organizacion_id');
    }

    protected static function newFactory(): OrganizacionFactory
    {
        return OrganizacionFactory::new();
    }

    public function estaActiva(): bool
    {
        return $this->estado === 'activo';
    }
}
