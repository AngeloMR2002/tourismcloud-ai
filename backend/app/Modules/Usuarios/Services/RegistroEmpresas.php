<?php

namespace App\Modules\Usuarios\Services;

use App\Modules\Usuarios\Mail\EmpresaAprobada;
use App\Modules\Usuarios\Mail\EmpresaRechazada;
use App\Modules\Usuarios\Mail\RegistroConCorreoExistente;
use App\Modules\Usuarios\Mail\SolicitudEmpresaPorRevisar;
use App\Modules\Usuarios\Mail\VerificacionCorreoEmpresa;
use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use App\Services\DirectorioEmpresas;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Registro de empresas por autoservicio: solicitud «pendiente», confirmación del correo con un enlace firmado,
 * revisión de la plataforma (aprobar o rechazar) y limpieza de las solicitudes abandonadas.
 *
 * Los correos se envían dentro de la petición: si el envío falla, el cambio ya está guardado y el método
 * devuelve false para avisar (el enlace de confirmación se puede pedir otra vez).
 */
class RegistroEmpresas
{
    public const int MINUTOS_ENLACE = 60;

    /** Días que se conserva una solicitud cuyo correo nunca se confirmó. */
    public const int DIAS_SIN_CONFIRMAR = 7;

    /** Días que se conserva una solicitud rechazada; mientras tanto el nombre y el correo siguen ocupados. */
    public const int DIAS_RECHAZADA = 30;

    public function __construct(private readonly DirectorioEmpresas $directorio) {}

    /**
     * Crea la empresa pendiente y su administrador sin verificar, y envía el enlace de confirmación. Si el correo
     * ya tiene cuenta no se crea nada: se avisa al dueño del correo y la respuesta es la misma para quien registra.
     *
     * @param  array{empresa_nombre: string, ruc: string, tipo: string, descripcion?: ?string, whatsapp?: ?string, nombre: string, apellido: string, email: string, password: string}  $datos
     * @return bool Si el correo se pudo enviar.
     */
    public function registrar(array $datos, string $idioma): bool
    {
        $existente = Usuario::query()->whereRaw('LOWER(email) = ?', [Str::lower($datos['email'])])->first();
        if ($existente !== null) {
            return $this->enviar($existente->email, new RegistroConCorreoExistente, $idioma);
        }

        $administrador = DB::transaction(function () use ($datos, $idioma): Usuario {
            $empresa = Organizacion::create([
                'nombre' => $datos['empresa_nombre'],
                'ruc' => $datos['ruc'],
                'slug' => Organizacion::slugDisponible($datos['empresa_nombre']),
                'tipo' => $datos['tipo'],
                'descripcion' => $datos['descripcion'] ?? null,
                'whatsapp' => $datos['whatsapp'] ?? null,
                'idioma' => $idioma,
                'estado' => 'pendiente',
            ]);

            return Usuario::create([
                'organizacion_id' => $empresa->id,
                'nombre' => $datos['nombre'],
                'apellido' => $datos['apellido'],
                'email' => $datos['email'],
                'password' => $datos['password'],
                'rol' => 'administrador',
                'estado' => 'activo',
            ]);
        });

        return $this->enviarVerificacion($administrador);
    }

    /** Solo para solicitudes pendientes cuyo correo aún no se confirmó; en otro caso no hace nada. */
    public function reenviarVerificacion(string $email): void
    {
        $administrador = Usuario::query()
            ->whereRaw('LOWER(email) = ?', [Str::lower($email)])
            ->where('rol', 'administrador')
            ->whereNull('email_verified_at')
            ->whereHas('organizacion', fn ($consulta) => $consulta->where('estado', 'pendiente'))
            ->first();

        if ($administrador !== null) {
            $this->enviarVerificacion($administrador);
        }
    }

    public function enviarVerificacion(Usuario $administrador): bool
    {
        // Firma relativa: el enlace sigue siendo válido detrás del gateway o de un balanceador.
        $ruta = URL::temporarySignedRoute('empresa.registro.verificar', now()->addMinutes(self::MINUTOS_ENLACE), [
            'usuario' => $administrador->id,
            'hash' => sha1(Str::lower($administrador->email)),
        ], absolute: false);

        return $this->enviar(
            $administrador->email,
            new VerificacionCorreoEmpresa($administrador, $administrador->organizacion, url($ruta)),
            $administrador->organizacion->idioma,
        );
    }

    /**
     * Marca el correo como confirmado. Si es el administrador de una solicitud pendiente, avisa a la plataforma
     * (solo la primera vez). También se usa cuando la persona entra con Google, que ya confirmó el correo.
     */
    public function confirmarCorreo(Usuario $usuario): void
    {
        if ($usuario->email_verified_at !== null) {
            return;
        }

        $usuario->forceFill(['email_verified_at' => now()])->save();
        $empresa = $usuario->organizacion;

        if ($empresa?->estaPendiente() && $usuario->isAdministrador()) {
            $plataforma = Usuario::query()->where('rol', 'administrador_plataforma')->where('estado', 'activo')->get();
            foreach ($plataforma as $revisor) {
                $this->enviar($revisor->email, new SolicitudEmpresaPorRevisar($empresa, $usuario), config('app.locale'));
            }
        }
    }

    /** @return bool Si el aviso al administrador de la empresa se pudo enviar. */
    public function aprobar(Organizacion $empresa, Usuario $revisor): bool
    {
        $empresa->update(['estado' => 'activo', 'revisada_at' => now(), 'revisada_por' => $revisor->id]);
        $this->directorio->olvidar();
        $administrador = $empresa->administradorInicial;

        return $administrador === null
            || $this->enviar($administrador->email, new EmpresaAprobada($empresa, $administrador), $empresa->idioma);
    }

    /**
     * Solo se avisa si el correo está confirmado: así nadie usa el registro para enviar correos a terceros.
     *
     * @return bool Si el aviso se pudo enviar (o no hacía falta).
     */
    public function rechazar(Organizacion $empresa, Usuario $revisor, string $motivo): bool
    {
        $empresa->update(['estado' => 'rechazada', 'motivo_rechazo' => $motivo, 'revisada_at' => now(), 'revisada_por' => $revisor->id]);
        $administrador = $empresa->administradorInicial;

        return $administrador?->email_verified_at === null
            || $this->enviar($administrador->email, new EmpresaRechazada($empresa, $administrador), $empresa->idioma);
    }

    /**
     * Borra las solicitudes sin confirmar después de 7 días y las rechazadas después de 30, con sus cuentas.
     *
     * @return array{sin_confirmar: int, rechazadas: int}
     */
    public function limpiarSolicitudes(): array
    {
        $sinConfirmar = Organizacion::query()
            ->where('estado', 'pendiente')
            ->where('created_at', '<', now()->subDays(self::DIAS_SIN_CONFIRMAR))
            ->whereDoesntHave('usuarios', fn ($consulta) => $consulta->whereNotNull('email_verified_at'))
            ->pluck('id');
        $rechazadas = Organizacion::query()
            ->where('estado', 'rechazada')
            ->where('revisada_at', '<', now()->subDays(self::DIAS_RECHAZADA))
            ->pluck('id');

        DB::transaction(function () use ($sinConfirmar, $rechazadas): void {
            $ids = $sinConfirmar->merge($rechazadas);
            DB::table('usuarios')->whereIn('organizacion_id', $ids)->delete();
            Organizacion::query()->whereIn('id', $ids)->delete();
        });

        return ['sin_confirmar' => $sinConfirmar->count(), 'rechazadas' => $rechazadas->count()];
    }

    /** Envía un correo en el idioma indicado; un fallo del servidor de correo se registra y no interrumpe. */
    private function enviar(string $destinatario, Mailable $correo, string $idioma): bool
    {
        try {
            Mail::to($destinatario)->locale($idioma)->send($correo);

            return true;
        } catch (\Throwable $error) {
            // Sin el destinatario: el log no debe guardar datos personales.
            Log::error('No se pudo enviar un correo del registro de empresas.', [
                'correo' => class_basename($correo),
                'error' => $error->getMessage(),
            ]);

            return false;
        }
    }
}
