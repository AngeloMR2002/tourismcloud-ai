
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Eliminar primero la tabla dependiente.
        Schema::dropIfExists('itinerario_servicios');

        // Eliminar tablas obsoletas.
        Schema::dropIfExists('servicios_turisticos');
        Schema::dropIfExists('resenas');
        Schema::dropIfExists('solicitudes_ia');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Esta migración no restaura las tablas ni sus registros.
        // Para recuperarlos será necesario restaurar un respaldo
        // de la base de datos.
    }
};
