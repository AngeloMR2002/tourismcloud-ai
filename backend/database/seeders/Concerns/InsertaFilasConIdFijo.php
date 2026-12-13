<?php

namespace Database\Seeders\Concerns;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Inserta filas con ID fijo sin pisar datos existentes y deja la secuencia por delante del mayor ID. */
trait InsertaFilasConIdFijo
{
    /**
     * @param  list<array<string, mixed>>  $filas
     */
    private function insertarConIdFijo(string $tabla, string $columnaUnica, array $filas): void
    {
        DB::table($tabla)->insertOrIgnore($filas);

        $existentes = DB::table($tabla)->whereIn('id', array_column($filas, 'id'))->pluck($columnaUnica, 'id');
        foreach ($filas as $fila) {
            if ($existentes->get($fila['id']) !== $fila[$columnaUnica]) {
                throw new RuntimeException("El ID {$fila['id']} de {$tabla} ya pertenece a otro registro ({$columnaUnica} distinto de «{$fila[$columnaUnica]}»).");
            }
        }

        DB::statement("
            SELECT setval(secuencia, GREATEST(pg_sequence_last_value(secuencia), maximo))
            FROM (
                SELECT pg_get_serial_sequence(?, 'id')::regclass AS secuencia, MAX(id) AS maximo
                FROM {$tabla}
            ) AS ids
        ", [$tabla]);
    }
}
