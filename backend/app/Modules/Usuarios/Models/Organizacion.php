<?php

namespace App\Modules\Usuarios\Models;

use Database\Factories\OrganizacionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/** Empresa de turismo que usa la plataforma; su personal pertenece a ella. */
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
        'plan',
        'plan_vence_el',
        'mp_suscripcion_id',
        'mp_suscripcion_estado',
        'mp_proximo_cobro_el',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['revisada_at' => 'datetime', 'plan_vence_el' => 'date', 'mp_proximo_cobro_el' => 'date'];
    }

    /** «pendiente» y «rechazada» solo existen para las empresas que se registran por su cuenta. */
    public const array ESTADOS = ['pendiente', 'activo', 'inactivo', 'rechazada'];

    public const array TIPOS = ['agencia_viajes', 'operador_turistico', 'proveedor_servicios'];

    public const array IDIOMAS = ['es', 'en'];

    public const array PLANES = ['gratis', 'pro'];

    /** Personal activo que admite cada plan. Gratis: una persona por rol de empresa. */
    public const array LIMITE_PERSONAL = ['gratis' => 3, 'pro' => 10];

    /** Precio mensual del plan Pro, en soles: lo cobra Mercado Pago cada mes. */
    public const int PRECIO_PRO = 99;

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

    /** El plan Pro rige hasta el final del día de vencimiento; después, la empresa tiene los límites de Gratis. */
    public function planVigente(): string
    {
        return $this->plan === 'pro' && $this->plan_vence_el !== null && ! $this->plan_vence_el->endOfDay()->isPast()
            ? 'pro' : 'gratis';
    }

    public function proVencido(): bool
    {
        return $this->plan === 'pro' && $this->planVigente() === 'gratis';
    }

    /** Hay una suscripción que Mercado Pago sigue cobrando (o intentará cobrar) cada mes. */
    public function tieneSuscripcionActiva(): bool
    {
        return in_array($this->mp_suscripcion_estado, ['authorized', 'paused'], true);
    }

    public function limitePersonal(): int
    {
        return self::LIMITE_PERSONAL[$this->planVigente()];
    }

    public function personalActivo(): int
    {
        return $this->usuarios()->where('estado', 'activo')->count();
    }
}
