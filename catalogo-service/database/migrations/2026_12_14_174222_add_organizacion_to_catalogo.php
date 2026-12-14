<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada recurso del catálogo pertenece a una empresa (organización del backend).
 * Los datos existentes se asignan a la empresa inicial y los hijos heredan la
 * empresa de su destino; la FK compuesta impide mezclar empresas.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array HIJOS = ['atractivos', 'establecimientos', 'actividades', 'rutas'];

    public function up(): void
    {
        $empresaInicial = config('app.empresa_organizacion_id');

        if (! is_int($empresaInicial) || $empresaInicial < 1) {
            throw new RuntimeException('EMPRESA_ORGANIZACION_ID debe ser un entero positivo.');
        }

        DB::update('UPDATE destinos SET organizacion_id = ? WHERE organizacion_id IS NULL', [$empresaInicial]);
        DB::statement('ALTER TABLE destinos ALTER COLUMN organizacion_id SET NOT NULL');
        DB::statement('ALTER TABLE destinos ADD CONSTRAINT chk_destinos_organizacion CHECK (organizacion_id > 0)');
        DB::statement('ALTER TABLE destinos ADD CONSTRAINT uq_destinos_id_organizacion UNIQUE (id, organizacion_id)');

        foreach ($this->hijos() as $tabla) {
            DB::statement("ALTER TABLE {$tabla} ADD COLUMN organizacion_id BIGINT");
            DB::statement("UPDATE {$tabla} SET organizacion_id = destinos.organizacion_id FROM destinos WHERE destinos.id = {$tabla}.destino_id");
            DB::statement("ALTER TABLE {$tabla} ALTER COLUMN organizacion_id SET NOT NULL");
            DB::statement("ALTER TABLE {$tabla} DROP CONSTRAINT fk_{$tabla}_destino");
            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT fk_{$tabla}_destino FOREIGN KEY (destino_id, organizacion_id)
                REFERENCES destinos(id, organizacion_id) ON DELETE CASCADE");
            DB::statement("CREATE INDEX idx_{$tabla}_organizacion ON {$tabla}(organizacion_id)");
        }

        if (! Schema::hasTable('ruta_paradas')) {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION fn_ruta_paradas_misma_empresa() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (
                    SELECT 1 FROM rutas JOIN atractivos ON atractivos.id = NEW.atractivo_id
                    WHERE rutas.id = NEW.ruta_id AND rutas.organizacion_id <> atractivos.organizacion_id
                ) THEN
                    RAISE EXCEPTION 'La parada debe pertenecer a la empresa de la ruta.' USING ERRCODE = '23514';
                END IF;

                RETURN NEW;
            END
            $$;
            CREATE TRIGGER trg_ruta_paradas_misma_empresa BEFORE INSERT OR UPDATE OF ruta_id, atractivo_id
                ON ruta_paradas FOR EACH ROW EXECUTE FUNCTION fn_ruta_paradas_misma_empresa();
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS trg_ruta_paradas_misma_empresa ON ruta_paradas');
        DB::statement('DROP FUNCTION IF EXISTS fn_ruta_paradas_misma_empresa()');

        foreach ($this->hijos() as $tabla) {
            DB::statement("ALTER TABLE {$tabla} DROP CONSTRAINT fk_{$tabla}_destino");
            DB::statement("ALTER TABLE {$tabla} DROP COLUMN organizacion_id");
            DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT fk_{$tabla}_destino FOREIGN KEY (destino_id)
                REFERENCES destinos(id) ON DELETE CASCADE");
        }

        DB::statement('ALTER TABLE destinos DROP CONSTRAINT uq_destinos_id_organizacion');
        DB::statement('ALTER TABLE destinos DROP CONSTRAINT chk_destinos_organizacion');
        DB::statement('ALTER TABLE destinos ALTER COLUMN organizacion_id DROP NOT NULL');
    }

    /**
     * Tablas hijas presentes. En producción existen todas; los tests de PostgreSQL
     * montan solo las que necesitan.
     *
     * @return list<string>
     */
    private function hijos(): array
    {
        return array_values(array_filter(self::HIJOS, fn (string $tabla): bool => Schema::hasColumn($tabla, 'destino_id')));
    }
};
