<?php

namespace App\Modules\Usuarios\Models;

use Database\Factories\OrganizacionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** La empresa de turismo del sistema; su personal pertenece a ella. */
class Organizacion extends Model
{
    /** @use HasFactory<OrganizacionFactory> */
    use HasFactory;

    protected $table = 'organizaciones';

    protected $fillable = [
        'nombre',
        'ruc',
        'slug',
        'tipo',
        'descripcion',
        'estado',
        'logo_ruta',
        'idioma',
        'color_primario',
        'whatsapp',
        'correo_contacto',
        'revisada_at',
        'revisada_por',
        'motivo_rechazo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['revisada_at' => 'datetime'];
    }

    /** «pendiente» y «rechazada» solo existen para las empresas que se registran por su cuenta. */
    public const array ESTADOS = ['pendiente', 'activo', 'inactivo', 'rechazada'];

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

    /**
     * Primer administrador de la empresa: quien envió la solicitud de registro.
     *
     * @return HasOne<Usuario, $this>
     */
    public function administradorInicial(): HasOne
    {
        return $this->hasOne(Usuario::class, 'organizacion_id')->where('rol', 'administrador')->oldestOfMany();
    }

    protected static function newFactory(): OrganizacionFactory
    {
        return OrganizacionFactory::new();
    }

    public function estaActiva(): bool
    {
        return $this->estado === 'activo';
    }

    public function estaPendiente(): bool
    {
        return $this->estado === 'pendiente';
    }

    public function personalActivo(): int
    {
        return $this->usuarios()->where('estado', 'activo')->count();
    }
}
