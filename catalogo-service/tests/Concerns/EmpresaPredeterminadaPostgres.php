<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Los fixtures de los tests de PostgreSQL pertenecen por defecto a la empresa de los tokens de prueba. */
trait EmpresaPredeterminadaPostgres
{
    protected function asignarEmpresaPredeterminada(int $organizacion = 1): void
    {
        foreach (['destinos', 'atractivos', 'establecimientos', 'actividades', 'rutas'] as $tabla) {
            if (Schema::hasColumn($tabla, 'organizacion_id')) {
                DB::statement("ALTER TABLE {$tabla} ALTER COLUMN organizacion_id SET DEFAULT {$organizacion}");
            }
        }
    }
}
