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

    public const int ALMACEN_NO_DISPONIBLE = 2001;

    /**
     * @throws UnexpectedValueException Si la afirmación ya fue consumida o expiró.
     * @throws RuntimeException Si no es posible garantizar el registro atómico.
     */
    public function consumir(string $emisor, string $jti, int $expiracion, int $tolerancia): void
    {
        if ($tolerancia < 0 || $tolerancia > 5 || $expiracion > PHP_INT_MAX - $tolerancia) {
            throw new UnexpectedValueException('Afirmación inválida.', VerificadorIdentidadFirmada::JWT_INVALIDO);
        }

        $retencion = $expiracion + $tolerancia - time();

        if ($retencion <= 0) {
            throw new UnexpectedValueException('Afirmación inválida.', VerificadorIdentidadFirmada::JWT_INVALIDO);
        }

        $clave = 'identidad-consumida:'.hash('sha256', json_encode([$emisor, $jti], JSON_THROW_ON_ERROR));

        try {
            if (config('cache.stores.afirmaciones.driver') !== 'database'
                || config('cache.stores.afirmaciones.connection') !== 'pgsql_afirmaciones'
                || config('cache.stores.afirmaciones.table') !== 'identidad_afirmaciones_cache') {
                throw new RuntimeException('Almacén incompatible.');
            }

            $almacen = Cache::store('afirmaciones');

            if (! $almacen->getStore() instanceof DatabaseStore) {
                throw new RuntimeException('Almacén incompatible.');
            }

            $conexion = $almacen->getStore()->getConnection();

            if ($conexion->getName() !== 'pgsql_afirmaciones'
                || $conexion->getDriverName() !== 'pgsql'
                || $conexion->getDatabaseName() !== 'tourism_catalogo'
                || ($conexion->getConfig('options')[\PDO::ATTR_PERSISTENT] ?? null) !== false
                || $conexion->transactionLevel() !== 0) {
                throw new RuntimeException('Conexión de afirmaciones incompatible.');
            }

            $insertada = $almacen->add($clave, 1, $retencion);
        } catch (Throwable) {
            throw new RuntimeException('Registro de afirmaciones no disponible.', self::ALMACEN_NO_DISPONIBLE);
        }

        if ($insertada !== true) {
            throw new UnexpectedValueException('Afirmación reutilizada.', self::AFIRMACION_REUTILIZADA);
        }
    }
}
