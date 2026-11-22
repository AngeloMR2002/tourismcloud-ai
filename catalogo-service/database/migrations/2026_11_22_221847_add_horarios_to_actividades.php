<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('actividades', function (Blueprint $table): void {
            $table->boolean('horarios_configurados')->default(false);
        });
        Schema::table('horarios', function (Blueprint $table): void {
            $table->bigInteger('actividad_id')->nullable();
            $table->foreign('actividad_id', 'fk_horarios_actividad')->references('id')->on('actividades')->cascadeOnDelete();
            $table->index('actividad_id', 'idx_horarios_actividad');
        });
        DB::statement('ALTER TABLE horarios DROP CONSTRAINT chk_horarios_entidad');
        DB::statement('ALTER TABLE horarios ADD CONSTRAINT chk_horarios_entidad CHECK (num_nonnulls(establecimiento_id,atractivo_id,actividad_id)=1)');
        DB::statement('CREATE UNIQUE INDEX uq_horarios_actividad_dia ON horarios(actividad_id,dia) WHERE actividad_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::table('horarios')->whereNotNull('actividad_id')->delete();
        DB::statement('ALTER TABLE horarios DROP CONSTRAINT chk_horarios_entidad');
        Schema::table('horarios', function (Blueprint $table): void {
            $table->dropForeign('fk_horarios_actividad');
            $table->dropColumn('actividad_id');
        });
        DB::statement('ALTER TABLE horarios ADD CONSTRAINT chk_horarios_entidad CHECK (num_nonnulls(establecimiento_id,atractivo_id)=1)');
        Schema::table('actividades', function (Blueprint $table): void {
            $table->dropColumn('horarios_configurados');
        });
    }
};
