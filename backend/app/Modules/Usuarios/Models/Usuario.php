<?php

namespace App\Modules\Usuarios\Models;

// IMPORTANTE: Debe extender de Authenticatable
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Usuario extends Authenticatable
{
    use HasFactory, Notifiable;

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
        ];
    }

    /** Roles del personal de la empresa; el turista no pertenece a la empresa. */
    public const array ROLES_DE_EMPRESA = ['administrador', 'operador_turistico', 'proveedor'];

    public const array ROLES = ['administrador', 'operador_turistico', 'proveedor', 'turista'];

    /** @return BelongsTo<Organizacion, $this> */
    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    /** Administrador de la empresa: gestiona sus datos, su personal y la configuración de la IA. */
    public function isAdministrador(): bool
    {
        return $this->rol === 'administrador';
    }

    /** Moderación, preferencias y resumen: los gestiona el administrador. */
    public function isAdmin(): bool
    {
        return $this->isAdministrador();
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
