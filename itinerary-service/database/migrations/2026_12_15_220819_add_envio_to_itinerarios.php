<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Envío de un itinerario a la empresa de su destino. El turista lo envía (estado «confirmado») y la empresa lo
 * ve en su calendario, lo marca atendido o lo cancela con un motivo. Las fechas se fijan al enviar, porque el
 * plan no se puede editar mientras está enviado, y permiten consultar el calendario por rango sin leer los días.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE itinerarios
            ADD COLUMN enviado_at TIMESTAMP(0) WITHOUT TIME ZONE,
            ADD COLUMN fecha_inicio DATE,
            ADD COLUMN fecha_fin DATE,
            ADD COLUMN contacto_telefono VARCHAR(20),
            ADD COLUMN atendido_at TIMESTAMP(0) WITHOUT TIME ZONE,
            ADD COLUMN atendido_por BIGINT,
            ADD COLUMN motivo_cancelacion VARCHAR(500)');

        DB::statement('ALTER TABLE itinerarios DROP CONSTRAINT chk_itinerarios_estado');
        DB::statement("ALTER TABLE itinerarios ADD CONSTRAINT chk_itinerarios_estado
            CHECK (estado IN ('generado','guardado','activo','confirmado','finalizado','cancelado'))");
        // Un itinerario confirmado siempre tiene su envío completo; uno sin envío no tiene datos de envío.
        DB::statement("ALTER TABLE itinerarios ADD CONSTRAINT chk_itinerarios_envio CHECK (
            (estado <> 'confirmado' OR (enviado_at IS NOT NULL AND fecha_inicio IS NOT NULL AND fecha_fin IS NOT NULL))
            AND (enviado_at IS NOT NULL OR (fecha_inicio IS NULL AND fecha_fin IS NULL AND contacto_telefono IS NULL
                AND atendido_at IS NULL AND atendido_por IS NULL AND motivo_cancelacion IS NULL))
            AND (fecha_fin IS NULL OR fecha_fin >= fecha_inicio)
            AND ((atendido_at IS NULL) = (atendido_por IS NULL)))");
        DB::statement("ALTER TABLE itinerarios ADD CONSTRAINT chk_itinerarios_cancelacion
            CHECK (motivo_cancelacion IS NULL OR estado = 'cancelado')");
        DB::statement('CREATE INDEX idx_itinerarios_calendario ON itinerarios(organizacion_id, fecha_inicio, fecha_fin)
            WHERE enviado_at IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement("UPDATE itinerarios SET estado = 'guardado' WHERE estado = 'confirmado'");
        DB::statement('DROP INDEX IF EXISTS idx_itinerarios_calendario');
        DB::statement('ALTER TABLE itinerarios DROP CONSTRAINT IF EXISTS chk_itinerarios_cancelacion');
        DB::statement('ALTER TABLE itinerarios DROP CONSTRAINT IF EXISTS chk_itinerarios_envio');
        DB::statement('ALTER TABLE itinerarios DROP CONSTRAINT chk_itinerarios_estado');
        DB::statement("ALTER TABLE itinerarios ADD CONSTRAINT chk_itinerarios_estado
            CHECK (estado IN ('generado','guardado','activo','finalizado','cancelado'))");
        DB::statement('ALTER TABLE itinerarios DROP COLUMN enviado_at, DROP COLUMN fecha_inicio, DROP COLUMN fecha_fin,
            DROP COLUMN contacto_telefono, DROP COLUMN atendido_at, DROP COLUMN atendido_por, DROP COLUMN motivo_cancelacion');
    }
};
