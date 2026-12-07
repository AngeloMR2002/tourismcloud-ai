<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Borra las filas caducadas de los almacenes de caché en base de datos. Laravel solo elimina una entrada
 * caducada cuando alguien vuelve a leerla, así que las claves que no se repiten (límites por IP o correo,
 * identificadores de JWT ya usados) se acumularían para siempre.
 *
 * Solo borra lo que ya caducó: repetirla, o ejecutarla en varias instancias a la vez, no tiene efectos.
 */
final class LimpiezaCacheCaducada
{
    private const int LOTE = 1000;

    /**
     * @param  list<string>  $almacenes  Almacenes de config('cache.stores') con driver "database".
     * @return array<string, int> Filas borradas por tabla.
     */
    public function limpiar(array $almacenes): array
    {
        $borradas = [];
        foreach ($this->tablas($almacenes) as [$conexion, $tabla]) {
            $borradas[$tabla] = ($borradas[$tabla] ?? 0) + $this->borrarCaducadas($conexion, $tabla);
        }

        return $borradas;
    }

    /**
     * Tabla de entradas y, si el almacén las usa, tabla de bloqueos, sin repetir.
     *
     * @param  list<string>  $almacenes
     * @return list<array{0: string|null, 1: string}>
     */
    private function tablas(array $almacenes): array
    {
        $tablas = [];
        foreach ($almacenes as $almacen) {
            $configuracion = config("cache.stores.{$almacen}");
            if (! is_array($configuracion) || ($configuracion['driver'] ?? null) !== 'database'
                || ! is_string($configuracion['table'] ?? null)) {
                throw new LogicException("El almacén de caché {$almacen} no usa la base de datos.");
            }
            $conexion = $configuracion['connection'] ?? null;
            $tablas["{$conexion}|{$configuracion['table']}"] = [$conexion, $configuracion['table']];
            if (array_key_exists('lock_table', $configuracion)) {
                $conexionBloqueos = $configuracion['lock_connection'] ?? $conexion;
                $tablaBloqueos = $configuracion['lock_table'] ?? 'cache_locks';
                $tablas["{$conexionBloqueos}|{$tablaBloqueos}"] = [$conexionBloqueos, $tablaBloqueos];
            }
        }

        return array_values($tablas);
    }

    /** Borra por lotes para no bloquear la tabla mientras los servicios la usan. */
    private function borrarCaducadas(?string $conexion, string $tabla): int
    {
        $ahora = now()->getTimestamp();
        $total = 0;
        do {
            $claves = DB::connection($conexion)->table($tabla)
                ->where('expiration', '<=', $ahora)->limit(self::LOTE)->pluck('key');
            if ($claves->isEmpty()) {
                break;
            }
            $total += DB::connection($conexion)->table($tabla)
                ->whereIn('key', $claves->all())->where('expiration', '<=', $ahora)->delete();
        } while ($claves->count() === self::LOTE);

        return $total;
    }
}
