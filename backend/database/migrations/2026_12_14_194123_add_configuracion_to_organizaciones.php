<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Configuración de cada empresa para su portal (/e/{slug}): dirección, logo, idioma, color y contacto.
 * Las empresas existentes reciben un slug a partir de su nombre.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement('LOCK TABLE organizaciones IN SHARE ROW EXCLUSIVE MODE');

            DB::statement('ALTER TABLE organizaciones
                ADD COLUMN slug VARCHAR(60),
                ADD COLUMN logo_ruta VARCHAR(255),
                ADD COLUMN idioma VARCHAR(2) NOT NULL DEFAULT \'es\',
                ADD COLUMN color_primario VARCHAR(7),
                ADD COLUMN whatsapp VARCHAR(15),
                ADD COLUMN correo_contacto VARCHAR(150)');

            $usados = [];
            foreach (DB::table('organizaciones')->orderBy('id')->get(['id', 'nombre']) as $organizacion) {
                $base = Str::limit(Str::slug($organizacion->nombre), 50, '') ?: 'empresa';
                $base = trim($base, '-');
                $slug = $base;
                for ($sufijo = 2; in_array($slug, $usados, true) || in_array($slug, self::reservados(), true); $sufijo++) {
                    $slug = $base.'-'.$sufijo;
                }
                $usados[] = $slug;
                DB::table('organizaciones')->where('id', $organizacion->id)->update(['slug' => $slug]);
            }

            DB::statement('ALTER TABLE organizaciones ALTER COLUMN slug SET NOT NULL');
            DB::statement('ALTER TABLE organizaciones ADD CONSTRAINT uq_organizaciones_slug UNIQUE (slug)');
            DB::statement("ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_slug CHECK (slug ~ '^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$')");
            DB::statement("ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_idioma CHECK (idioma IN ('es','en'))");
            DB::statement("ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_color CHECK (color_primario IS NULL OR color_primario ~ '^#[0-9a-f]{6}$')");
            DB::statement("ALTER TABLE organizaciones ADD CONSTRAINT chk_organizaciones_whatsapp CHECK (whatsapp IS NULL OR whatsapp ~ '^[1-9][0-9]{7,14}$')");
        });
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE organizaciones
            DROP COLUMN slug,
            DROP COLUMN logo_ruta,
            DROP COLUMN idioma,
            DROP COLUMN color_primario,
            DROP COLUMN whatsapp,
            DROP COLUMN correo_contacto');
    }

    /** Copia de Organizacion::SLUGS_RESERVADOS: una migración no debe depender del modelo. */
    private static function reservados(): array
    {
        return ['admin', 'api', 'plataforma', 'login', 'logout', 'registro', 'e', 'catalogo', 'storage', 'build', 'up'];
    }
};
