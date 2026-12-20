<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plan de los turistas para la generación de itinerarios con IA: Gratis (3 por semana) o Pro (5 por semana), con la
 * suscripción de Mercado Pago. Solo los turistas pueden tener Pro. Cada propuesta generada queda en generaciones_ia,
 * el contador semanal (persistente y compartido entre instancias).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement("ALTER TABLE usuarios
                ADD COLUMN plan VARCHAR(10) NOT NULL DEFAULT 'gratis',
                ADD COLUMN plan_vence_el DATE,
                ADD COLUMN mp_suscripcion_id VARCHAR(64),
                ADD COLUMN mp_suscripcion_estado VARCHAR(20),
                ADD COLUMN mp_proximo_cobro_el DATE");
            DB::statement("ALTER TABLE usuarios ADD CONSTRAINT chk_usuarios_plan CHECK (plan IN ('gratis','pro'))");
            DB::statement("ALTER TABLE usuarios ADD CONSTRAINT chk_usuarios_plan_vence CHECK ((plan = 'pro') = (plan_vence_el IS NOT NULL))");
            DB::statement("ALTER TABLE usuarios ADD CONSTRAINT chk_usuarios_plan_turista CHECK (plan = 'gratis' OR rol = 'turista')");
            DB::statement('ALTER TABLE usuarios ADD CONSTRAINT uq_usuarios_mp_suscripcion UNIQUE (mp_suscripcion_id)');
            DB::statement("ALTER TABLE usuarios ADD CONSTRAINT chk_usuarios_mp_estado
                CHECK (mp_suscripcion_estado IS NULL OR mp_suscripcion_estado IN ('pending','authorized','paused','cancelled'))");
            DB::statement('ALTER TABLE usuarios ADD CONSTRAINT chk_usuarios_mp_completa
                CHECK ((mp_suscripcion_id IS NULL) = (mp_suscripcion_estado IS NULL))');

            DB::statement('CREATE TABLE generaciones_ia (
                id BIGSERIAL PRIMARY KEY,
                usuario_id BIGINT NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )');
            DB::statement('CREATE INDEX idx_generaciones_ia_usuario_fecha ON generaciones_ia (usuario_id, created_at)');
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::statement('DROP TABLE generaciones_ia');
            DB::statement('ALTER TABLE usuarios
                DROP COLUMN plan,
                DROP COLUMN plan_vence_el,
                DROP COLUMN mp_suscripcion_id,
                DROP COLUMN mp_suscripcion_estado,
                DROP COLUMN mp_proximo_cobro_el');
        });
    }
};
