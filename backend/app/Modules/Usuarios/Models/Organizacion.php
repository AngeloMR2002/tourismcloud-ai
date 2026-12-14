<?php

namespace App\Modules\Usuarios\Models;

use Database\Factories\OrganizacionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Empresa de turismo que usa la plataforma; su personal pertenece a ella. */
class Organizacion extends Model
{
    /** @use HasFactory<OrganizacionFactory> */
    use HasFactory;

    protected $table = 'organizaciones';

    protected $fillable = [
        'nombre',
        'slug',
        'tipo',
        'descripcion',
        'estado',
        'logo_ruta',
        'idioma',
        'color_primario',
        'whatsapp',
        'correo_contacto',
    ];

    public const array TIPOS = ['agencia_viajes', 'operador_turistico', 'proveedor_servicios'];

    public const array IDIOMAS = ['es', 'en'];

    /** Formato del slug del portal (/e/{slug}); el mismo CHECK existe en la base. */
    public const string PATRON_SLUG = '/\A[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?\z/';

    /** Primeros segmentos de URL de la plataforma que no pueden ser el slug de una empresa. */
    public const array SLUGS_RESERVADOS = ['admin', 'api', 'plataforma', 'login', 'logout', 'registro', 'e', 'catalogo', 'storage', 'build', 'up'];

    /** Genera un slug libre a partir del nombre comercial. */
    public static function slugDisponible(string $nombre): string
    {
        $base = trim(Str::limit(Str::slug($nombre), 50, ''), '-') ?: 'empresa';
        $slug = $base;

        for ($sufijo = 2; in_array($slug, self::SLUGS_RESERVADOS, true) || self::query()->where('slug', $slug)->exists(); $sufijo++) {
            $slug = $base.'-'.$sufijo;
        }

        return $slug;
    }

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
