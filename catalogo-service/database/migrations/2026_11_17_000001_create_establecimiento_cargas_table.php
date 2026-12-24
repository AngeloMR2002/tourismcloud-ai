<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('establecimiento_cargas', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->bigInteger('proveedor_id')->index();
            $table->string('tipo', 10);
            $table->string('ruta', 500);
            $table->timestamp('expira_at')->index();
            $table->timestamp('consumida_at')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('establecimiento_cargas');
    }
};
