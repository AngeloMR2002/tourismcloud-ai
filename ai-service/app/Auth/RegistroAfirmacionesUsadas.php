<?php

namespace App\Auth;

use App\Modules\SolicitudesIA\Repositories\SolicitudIARepository;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/** Impide reutilizar una afirmación: cada jti se registra una sola vez en Firestore. */
final class RegistroAfirmacionesUsadas
{
    public const int AFIRMACION_REUTILIZADA = 1002;

    public function __construct(private readonly SolicitudIARepository $repositorio) {}

    public function consumir(string $emisor, string $jti, int $expiracion, int $tolerancia): void
    {
        if ($expiracion + $tolerancia - time() <= 0) {
            throw new UnexpectedValueException('Afirmación vencida.', VerificadorIdentidadFirmada::JWT_INVALIDO);
        }

        $clave = hash('sha256', json_encode([$emisor, $jti], JSON_THROW_ON_ERROR));

        try {
            $insertada = $this->repositorio->registrarAfirmacionUsada($clave, $expiracion + $tolerancia);
        } catch (Throwable) {
            throw new RuntimeException('Registro de afirmaciones no disponible.');
        }

        if (! $insertada) {
            throw new UnexpectedValueException('Afirmación reutilizada.', self::AFIRMACION_REUTILIZADA);
        }
    }
}
