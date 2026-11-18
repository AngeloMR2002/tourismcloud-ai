<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE itinerarios DROP CONSTRAINT IF EXISTS fk_itinerarios_destino');
        DB::statement('ALTER TABLE preferencia_categoria DROP CONSTRAINT IF EXISTS fk_preferencia_categoria_categoria');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE itinerarios ADD CONSTRAINT fk_itinerarios_destino FOREIGN KEY (destino_id) REFERENCES destinos(id) ON DELETE CASCADE NOT VALID');
        DB::statement('ALTER TABLE preferencia_categoria ADD CONSTRAINT fk_preferencia_categoria_categoria FOREIGN KEY (categoria_id) REFERENCES categorias_interes(id) ON DELETE CASCADE NOT VALID');
    }
};
