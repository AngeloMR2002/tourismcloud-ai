<?php

namespace App\Modules\SolicitudesIA\Services;

use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class SolicitudIAService
{
    public function __construct(
        private readonly SolicitudIARepository $repositorio
    ) {}

    public function registrar(
        int $usuarioId,
        ?int $organizacionId,
        string $tipo,
        array $entrada,
        ?string $motor = null,
    ): string {
        if ($usuarioId <= 0) {
            throw new InvalidArgumentException(
                'El identificador del usuario no es válido.'
            );
        }

        if ($organizacionId !== null && $organizacionId <= 0) {
            throw new InvalidArgumentException(
                'El identificador de la organización no es válido.'
            );
        }

        if (trim($tipo) === '') {
            throw new InvalidArgumentException(
                'El tipo de solicitud es obligatorio.'
            );
        }

        $ahora = Carbon::now('UTC')->toIso8601String();

        return $this->repositorio->crear([
            'usuario_id' => $usuarioId,
            'organizacion_id' => $organizacionId,
            'tipo' => $tipo,
            'entrada' => $entrada,
            'resultado' => null,
            'estado' => 'pendiente',
            'motor' => $motor,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);
    }

    public function obtener(
        string $solicitudId,
        int $usuarioId
    ): ?array {
        if ($usuarioId <= 0) {
            throw new InvalidArgumentException(
                'El identificador del usuario no es válido.'
            );
        }

        $solicitud = $this->repositorio->obtener($solicitudId);

        if ($solicitud === null) {
            return null;
        }

        if ((int) ($solicitud['usuario_id'] ?? 0) !== $usuarioId) {
            return null;
        }

        return $solicitud;
    }

    public function iniciarProcesamiento(
        string $solicitudId,
        int $usuarioId
    ): void {
        $this->verificarPropiedad($solicitudId, $usuarioId);

        $this->repositorio->actualizar($solicitudId, [
            'estado' => 'procesando',
            'updated_at' => Carbon::now('UTC')->toIso8601String(),
        ]);
    }

    public function completar(
        string $solicitudId,
        int $usuarioId,
        array $resultado,
        string $motor,
        ?array $historial = null,
    ): void {
        $this->verificarPropiedad($solicitudId, $usuarioId);

        $this->repositorio->actualizar($solicitudId, [
            'estado' => 'completada',
            'resultado' => $resultado,
            'motor' => $motor,
            'updated_at' => Carbon::now('UTC')->toIso8601String(),
        ] + ($historial === null ? [] : ['historial' => $historial]));
    }

    public function marcarFallida(
        string $solicitudId,
        int $usuarioId,
        string $mensaje,
        ?array $historial = null,
    ): void {
        $this->verificarPropiedad($solicitudId, $usuarioId);

        $this->repositorio->actualizar($solicitudId, [
            'estado' => 'fallida',
            'error' => $mensaje,
            'updated_at' => Carbon::now('UTC')->toIso8601String(),
        ] + ($historial === null ? [] : ['historial' => $historial]));
    }

    private function verificarPropiedad(
        string $solicitudId,
        int $usuarioId
    ): void {
        $solicitud = $this->obtener($solicitudId, $usuarioId);

        if ($solicitud === null) {
            throw new InvalidArgumentException(
                'La solicitud no existe o no pertenece al usuario.'
            );
        }
    }
}
