<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cada itinerario pertenece a la empresa de su destino. Los itinerarios
 * existentes se asignan a la empresa inicial, la misma que recibió el catálogo.
 */
return new class extends Migration
{
    public function up(): void
    {
        $empresaInicial = config('app.empresa_organizacion_id');

        if (! is_int($empresaInicial) || $empresaInicial < 1) {
            throw new RuntimeException('EMPRESA_ORGANIZACION_ID debe ser un entero positivo.');
        }

        DB::statement('ALTER TABLE itinerarios ADD COLUMN organizacion_id BIGINT');
        DB::update('UPDATE itinerarios SET organizacion_id = ?', [$empresaInicial]);
        DB::statement('ALTER TABLE itinerarios ALTER COLUMN organizacion_id SET NOT NULL');
        DB::statement('ALTER TABLE itinerarios ADD CONSTRAINT chk_itinerarios_organizacion CHECK (organizacion_id > 0)');
        DB::statement('CREATE INDEX idx_itinerarios_organizacion_preferencia ON itinerarios(organizacion_id, preferencia_id)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE itinerarios DROP COLUMN organizacion_id');
    }
};
