<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RUC de cada empresa y su plan (gratis o pro). El plan Pro lo activa la plataforma a mano, tras recibir el pago,
 * con una fecha de vencimiento; pasada esa fecha la empresa vuelve a tener los límites del plan Gratis.
 * Las empresas existentes quedan sin RUC hasta que la plataforma lo complete.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement("ALTER TABLE organizaciones
                ADD COLUMN ruc VARCHAR(11),
                ADD COLUMN plan VARCHAR(10) NOT NULL DEFAULT 'gratis',
                ADD COLUMN plan_vence_el DATE,
                ADD COLUMN pro_solicitado_at TIMESTAMP");
            DB::statement('ALTER TABLE organizaciones ADD CONSTRAINT uq_organizaciones_ruc UNIQUE (ruc)');
            DB::statement("ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_ruc
                CHECK (ruc IS NULL OR ruc ~ '^(10|15|17|20)[0-9]{9}$')");
            DB::statement("ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_plan CHECK (plan IN ('gratis','pro'))");
            DB::statement("ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_plan_vence
                CHECK ((plan = 'pro') = (plan_vence_el IS NOT NULL))");
        });
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE organizaciones
            DROP COLUMN ruc,
            DROP COLUMN plan,
            DROP COLUMN plan_vence_el,
            DROP COLUMN pro_solicitado_at');
    }
};
