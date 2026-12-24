<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Roles de plataforma y de empresa: el administrador de la plataforma y el turista no pertenecen a
 * ninguna empresa; el administrador de empresa, el operador y el proveedor siempre pertenecen a una.
 * Una empresa con usuarios ya no puede borrarse: se desactiva.
 */
return new class extends Migration
{
    private const ROLES_DE_EMPRESA = "'administrador','operador_turistico','proveedor'";

    private const ROLES_SIN_EMPRESA = "'administrador_plataforma','turista'";

    public function up(): void
    {
        DB::transaction(function (): void {
            DB::statement('LOCK TABLE usuarios IN SHARE ROW EXCLUSIVE MODE');

            $invalidos = DB::table('usuarios')
                ->where(fn ($consulta) => $consulta
                    ->whereIn('rol', ['administrador', 'operador_turistico', 'proveedor'])->whereNull('organizacion_id'))
                ->orWhere(fn ($consulta) => $consulta->where('rol', 'turista')->whereNotNull('organizacion_id'))
                ->orderBy('id')
                ->pluck('email', 'id');

            if ($invalidos->isNotEmpty()) {
                $detalle = $invalidos->map(fn (string $email, int $id): string => "#{$id} {$email}")->implode(', ');

                throw new RuntimeException(
                    "No se pueden aplicar los roles por empresa: {$invalidos->count()} usuario(s) no cumplen la regla "
                    ."(administrador, operador y proveedor necesitan empresa; el turista no la tiene): {$detalle}. "
                    .'Asigna la empresa o cambia el rol antes de migrar.'
                );
            }

            DB::statement('ALTER TABLE usuarios DROP CONSTRAINT chk_usuarios_rol');
            DB::statement('ALTER TABLE usuarios ADD CONSTRAINT chk_usuarios_rol CHECK (rol IN ('.self::ROLES_SIN_EMPRESA.', '.self::ROLES_DE_EMPRESA.'))');
            DB::statement('ALTER TABLE usuarios ADD CONSTRAINT chk_usuarios_rol_empresa CHECK ('
                .'(rol IN ('.self::ROLES_SIN_EMPRESA.') AND organizacion_id IS NULL) OR '
                .'(rol IN ('.self::ROLES_DE_EMPRESA.') AND organizacion_id IS NOT NULL))');

            // Con ON DELETE SET NULL, borrar una empresa dejaría a su personal sin empresa y violaría la regla.
            DB::statement('ALTER TABLE usuarios DROP CONSTRAINT usuarios_organizacion_id_foreign');
            DB::statement('ALTER TABLE usuarios ADD CONSTRAINT usuarios_organizacion_id_foreign '
                .'FOREIGN KEY (organizacion_id) REFERENCES organizaciones (id) ON DELETE RESTRICT');
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            if (DB::table('usuarios')->where('rol', 'administrador_plataforma')->exists()) {
                throw new RuntimeException('Hay administradores de plataforma: cambia su rol antes de revertir esta migración.');
            }

            DB::statement('ALTER TABLE usuarios DROP CONSTRAINT usuarios_organizacion_id_foreign');
            DB::statement('ALTER TABLE usuarios ADD CONSTRAINT usuarios_organizacion_id_foreign '
                .'FOREIGN KEY (organizacion_id) REFERENCES organizaciones (id) ON DELETE SET NULL');
            DB::statement('ALTER TABLE usuarios DROP CONSTRAINT chk_usuarios_rol_empresa');
            DB::statement('ALTER TABLE usuarios DROP CONSTRAINT chk_usuarios_rol');
            DB::statement("ALTER TABLE usuarios ADD CONSTRAINT chk_usuarios_rol CHECK (rol IN ('administrador','operador_turistico','proveedor','turista'))");
        });
    }
};
