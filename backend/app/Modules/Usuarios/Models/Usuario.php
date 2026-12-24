<?php

namespace App\Modules\Usuarios\Models;

// IMPORTANTE: Debe extender de Authenticatable
use App\Modules\Usuarios\Models\Concerns\TienePlanPro;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Usuario extends Authenticatable
{
    use HasFactory, Notifiable, TienePlanPro;

    // 1. Especificar la tabla (porque Laravel por defecto buscaría 'users')
    protected $table = 'usuarios';

    // 2. Campos asignables masivamente
    protected $fillable = [
        'organizacion_id',
        'nombre',
        'apellido',
        'email',
        'google_id',
        'email_verified_at',
        'password',
        'rol',
        'estado',
        'plan',
        'plan_vence_el',
        'mp_suscripcion_id',
        'mp_suscripcion_estado',
        'mp_proximo_cobro_el',
    ];

    // 3. Campos ocultos (no se envían en JSON/API)
    protected $hidden = [
        'password',
        'remember_token',
    ];

    // 4. Casteo de atributos
    protected function casts(): array
    {
        return [
            'organizacion_id' => 'integer',
            'email_verified_at' => 'datetime',
            'password' => 'hashed', // Laravel 11 hashea automáticamente
            'plan_vence_el' => 'date',
            'mp_proximo_cobro_el' => 'date',
        ];
    }

    /** Roles que siempre pertenecen a una empresa; los demás (plataforma y turista) no tienen empresa. */
    public const array ROLES_DE_EMPRESA = ['administrador', 'operador_turistico', 'proveedor'];

    public const array ROLES = ['administrador_plataforma', 'administrador', 'operador_turistico', 'proveedor', 'turista'];

    /** Plan Pro del turista: más itinerarios con IA por semana (ver CuotaSemanalIA). Precio mensual en soles. */
    public const float PRECIO_PRO = 9.90;

    public const string PREFIJO_SUSCRIPCION = 'usuario-';

    /** @return BelongsTo<Organizacion, $this> */
    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    /** Administrador de la plataforma: gestiona las empresas y no pertenece a ninguna. */
    public function isAdministradorPlataforma(): bool
    {
        return $this->rol === 'administrador_plataforma';
    }

    /** Administrador de una empresa: gestiona solo los datos y el personal de su empresa. */
    public function isAdministrador(): bool
    {
        return $this->rol === 'administrador';
    }

    /** Cualquiera de los dos administradores (moderación, preferencias, resumen). */
    public function isAdmin(): bool
    {
        return $this->isAdministrador() || $this->isAdministradorPlataforma();
    }

    public function isOperador(): bool
    {
        return $this->rol === 'operador_turistico';
    }

    public function isProveedor(): bool
    {
        return $this->rol === 'proveedor';
    }

    public function isTurista(): bool
    {
        return $this->rol === 'turista';
    }

    /** El personal de una empresa desactivada pierde el acceso; quien no tiene empresa no depende de ninguna. */
    public function perteneceAEmpresaActiva(): bool
    {
        if ($this->organizacion_id === null) {
            return true;
        }

        return $this->organizacion?->estaActiva() === true;
    }

    /**
     * Clave de traducción que explica por qué el personal no puede entrar todavía (o ya no puede), según el
     * estado de su empresa; null si su empresa está activa o no tiene empresa.
     */
    public function motivoSinAccesoPorEmpresa(): ?string
    {
        if ($this->perteneceAEmpresaActiva()) {
            return null;
        }

        return match ($this->organizacion?->estado) {
            'pendiente' => $this->email_verified_at === null ? 'auth.company_email_unverified' : 'auth.company_pending',
            'rechazada' => 'auth.company_rejected',
            default => 'auth.company_inactive',
        };
    }

    public function homeUrl(): string
    {
        return match ($this->rol) {
            'administrador_plataforma' => route('plataforma.empresas.index'),
            'administrador' => route('admin.usuarios.index'),
            'operador_turistico' => route('operador.atractivos.index'),
            'proveedor' => route('proveedor.establecimientos.index'),
            default => route('catalogo.atractivos.index'),
        };
    }

    public function rolEtiqueta(): string
    {
        return __('admin_users.roles.'.$this->rol);
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
