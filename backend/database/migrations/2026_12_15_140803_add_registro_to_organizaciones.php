<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Registro de empresas por autoservicio: una solicitud queda «pendiente» hasta que la plataforma la aprueba
 * (pasa a «activo») o la rechaza con un motivo («rechazada»). Se guarda quién la revisó y cuándo.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement('ALTER TABLE organizaciones
                ADD COLUMN revisada_at TIMESTAMP,
                ADD COLUMN revisada_por BIGINT REFERENCES usuarios(id) ON DELETE SET NULL,
                ADD COLUMN motivo_rechazo VARCHAR(500)');
            DB::statement('ALTER TABLE organizaciones DROP CONSTRAINT chk_organizaciones_estado');
            DB::statement("ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_estado
                CHECK (estado IN ('pendiente','activo','inactivo','rechazada'))");
            DB::statement("ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_rechazo
                CHECK ((estado = 'rechazada') = (motivo_rechazo IS NOT NULL))");
            DB::statement("CREATE INDEX idx_organizaciones_solicitudes ON organizaciones (created_at)
                WHERE estado IN ('pendiente','rechazada')");
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $solicitudes = DB::table('organizaciones')->whereIn('estado', ['pendiente', 'rechazada'])->count();
            if ($solicitudes > 0) {
                throw new RuntimeException("Hay {$solicitudes} solicitudes de empresa pendientes o rechazadas: resuélvelas antes de revertir.");
            }

            DB::statement('DROP INDEX idx_organizaciones_solicitudes');
            DB::statement('ALTER TABLE organizaciones DROP CONSTRAINT chk_organizaciones_rechazo');
            DB::statement('ALTER TABLE organizaciones DROP CONSTRAINT chk_organizaciones_estado');
            DB::statement("ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_estado CHECK (estado IN ('activo','inactivo'))");
            DB::statement('ALTER TABLE organizaciones DROP COLUMN revisada_at, DROP COLUMN revisada_por, DROP COLUMN motivo_rechazo');
        });
    }
};
