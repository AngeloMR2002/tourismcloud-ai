<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\InsertaFilasConIdFijo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Datos reales de la empresa usuaria (Antonella Tours, Chimbote), válidos en cualquier entorno.
 *
 * Las cuentas 101–103 solo existen para firmar las reseñas publicadas de la agencia que carga
 * CatalogoSeeder: están inactivas y sin contraseña, así que no pueden iniciar sesión. Las cuentas del
 * personal de la empresa no se crean aquí; las registra el administrador desde el panel.
 */
class EmpresaSeeder extends Seeder
{
    use InsertaFilasConIdFijo;

    public const int ORGANIZACION_ID = 1;

    public function run(): void
    {
        $organizacion = [
            'id' => self::ORGANIZACION_ID,
            'nombre' => 'Antonella Tours',
            'slug' => 'antonella-tours',
            'idioma' => 'es',
            'color_primario' => '#16734f',
            'tipo' => 'agencia_viajes',
            'descripcion' => 'Agencia de viajes y turismo de Chimbote (Áncash) desde 2002: tours locales, paquetes nacionales y viajes de promoción escolar.',
            'estado' => 'activo',
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $autoresResenas = [];
        foreach ([101 => ['Isabel', 'G.'], 102 => ['Sumaq', 'W.'], 103 => ['Marcos', 'A.']] as $id => [$nombre, $apellido]) {
            $autoresResenas[] = [
                'id' => $id,
                'organizacion_id' => null,
                'nombre' => $nombre,
                'apellido' => $apellido,
                'email' => "resena-{$id}@antonellatours.invalid",
                'password' => null,
                'rol' => 'turista',
                'estado' => 'inactivo',
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::transaction(function () use ($organizacion, $autoresResenas): void {
            DB::statement('LOCK TABLE organizaciones, usuarios IN SHARE ROW EXCLUSIVE MODE');

            $this->insertarConIdFijo('organizaciones', 'nombre', [$organizacion]);
            $this->insertarConIdFijo('usuarios', 'email', $autoresResenas);
        });
    }
}
