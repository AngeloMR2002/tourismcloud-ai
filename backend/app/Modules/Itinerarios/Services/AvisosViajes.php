<?php

namespace App\Modules\Itinerarios\Services;

use App\Modules\Itinerarios\Mail\ViajeCancelado;
use App\Modules\Itinerarios\Mail\ViajeEnviado;
use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use App\Services\CatalogoRemoto;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Correos del calendario de viajes. Se envían en la misma petición (con MAIL_TIMEOUT); si el correo falla,
 * la acción ya quedó registrada: solo se deja constancia en el log, sin datos personales.
 */
class AvisosViajes
{
    public function __construct(private readonly CatalogoRemoto $catalogo) {}

    /** Avisa al operador asignado al destino; si no tiene uno activo, a los administradores de la empresa. */
    public function viajeEnviado(VistaItinerario $viaje, Usuario $turista): void
    {
        $empresa = Organizacion::query()->find($viaje->organizacion_id);
        $destino = $this->catalogo->porIds('destino', [$viaje->destino_id])->get($viaje->destino_id);
        if ($empresa === null || $destino === null || $viaje->envio === null) {
            return;
        }

        foreach ($this->personalAvisado($empresa, $destino->operador_id) as $destinatario) {
            $prefijo = $destinatario->isOperador() ? 'operador' : 'admin';
            $this->enviar($destinatario->email, new ViajeEnviado(
                $destinatario,
                trim($turista->nombre.' '.$turista->apellido),
                $viaje->nombre,
                $destino->nombre,
                $viaje->envio->fecha_inicio->format('d/m/Y'),
                $viaje->envio->fecha_fin->format('d/m/Y'),
                route($prefijo.'.calendario.show', $viaje->id),
            ), $empresa->idioma);
        }
    }

    /** Avisa al turista que la empresa canceló su viaje, con el motivo que escribió el personal. */
    public function viajeCancelado(VistaItinerario $viaje): void
    {
        $turista = Usuario::query()->whereKey($viaje->turista_id)->where('rol', 'turista')->first();
        $empresa = Organizacion::query()->find($viaje->organizacion_id);
        if ($turista === null || $empresa === null) {
            return;
        }

        $this->enviar($turista->email, new ViajeCancelado(
            $turista,
            $empresa->nombre,
            $viaje->nombre,
            (string) $viaje->envio?->motivo_cancelacion,
            route('itinerarios.show', $viaje->id),
        ), $empresa->idioma);
    }

    /** @return Collection<int, Usuario> */
    private function personalAvisado(Organizacion $empresa, ?string $operador): Collection
    {
        $activos = Usuario::query()->where('organizacion_id', $empresa->id)->where('estado', 'activo');
        $asignado = $operador === null ? null : (clone $activos)->whereKey($operador)->where('rol', 'operador_turistico')->first();

        return $asignado !== null ? collect([$asignado]) : $activos->where('rol', 'administrador')->get();
    }

    private function enviar(string $destinatario, Mailable $correo, ?string $idioma): void
    {
        try {
            Mail::to($destinatario)->locale($idioma ?: config('app.locale'))->send($correo);
        } catch (\Throwable $error) {
            Log::error('No se pudo enviar un correo del calendario de viajes.', [
                'correo' => class_basename($correo),
                'error' => $error->getMessage(),
            ]);
        }
    }
}
