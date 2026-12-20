<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Portada de cada destino (la sube el administrador de su empresa) y sus cargas temporales. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('destinos', function (Blueprint $table): void {
            $table->string('imagen_portada', 500)->nullable();
        });

        Schema::create('destino_cargas', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->bigInteger('usuario_id')->index();
            $table->string('ruta', 500);
            $table->timestamp('expira_at')->index();
            $table->timestamp('consumida_at')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('destino_cargas');
        Schema::table('destinos', function (Blueprint $table): void {
            $table->dropColumn('imagen_portada');
        });
    }
};
