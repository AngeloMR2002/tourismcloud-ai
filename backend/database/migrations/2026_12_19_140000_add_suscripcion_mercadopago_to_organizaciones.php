<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Suscripción del plan Pro con Mercado Pago: se guarda el identificador de la suscripción (preapproval), su estado
 * y la fecha del próximo cobro. La solicitud manual del plan Pro (pro_solicitado_at) deja de existir: el plan se
 * activa solo cuando Mercado Pago autoriza la suscripción.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement('ALTER TABLE organizaciones
                ADD COLUMN mp_suscripcion_id VARCHAR(64),
                ADD COLUMN mp_suscripcion_estado VARCHAR(20),
                ADD COLUMN mp_proximo_cobro_el DATE,
                DROP COLUMN pro_solicitado_at');
            DB::statement('ALTER TABLE organizaciones ADD CONSTRAINT uq_organizaciones_mp_suscripcion UNIQUE (mp_suscripcion_id)');
            DB::statement("ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_mp_estado
                CHECK (mp_suscripcion_estado IS NULL OR mp_suscripcion_estado IN ('pending','authorized','paused','cancelled'))");
            DB::statement('ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_mp_completa
                CHECK ((mp_suscripcion_id IS NULL) = (mp_suscripcion_estado IS NULL))');
        });
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE organizaciones
            DROP COLUMN mp_suscripcion_id,
            DROP COLUMN mp_suscripcion_estado,
            DROP COLUMN mp_proximo_cobro_el,
            ADD COLUMN pro_solicitado_at TIMESTAMP');
    }
};
