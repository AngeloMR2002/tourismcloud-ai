<?php

namespace App\Auth;

use Illuminate\Cache\DatabaseStore;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

final class RegistroAfirmacionesUsadas
{
    public const int AFIRMACION_REUTILIZADA = 1002;

    public function consumir(string $emisor, string $jti, int $expiracion, int $tolerancia): void
    {
        $retencion = $expiracion + $tolerancia - time();

        if ($retencion <= 0) {
            throw new UnexpectedValueException('Afirmación vencida.', VerificadorIdentidadFirmada::JWT_INVALIDO);
        }

        $clave = hash('sha256', json_encode([$emisor, $jti], JSON_THROW_ON_ERROR));

        try {
            $cache = Cache::store('afirmaciones');
            $almacen = $cache->getStore();

            if (! $almacen instanceof DatabaseStore || $almacen->getConnection()->transactionLevel() !== 0) {
                throw new RuntimeException('Almacén de afirmaciones incompatible.');
            }

            $insertada = $cache->add($clave, 1, $retencion);
        } catch (Throwable) {
            throw new RuntimeException('Registro de afirmaciones no disponible.');
        }

        if (! $insertada) {
            throw new UnexpectedValueException('Afirmación reutilizada.', self::AFIRMACION_REUTILIZADA);
        }
    }
}
