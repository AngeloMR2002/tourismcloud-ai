<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\InsertaFilasConIdFijo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/** Cuentas de demostración (contraseña «password»); solo local y testing. */
class BackendSeeder extends Seeder
{
    use InsertaFilasConIdFijo;

    /** Segunda empresa de prueba, con su propio catálogo (CatalogoSeeder) para probar el aislamiento. */
    private const int EMPRESA_ANDES = 2;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('BackendSeeder solo carga cuentas de demostración en local y testing.');
        }

        $organizaciones = [
            [
                'id' => self::EMPRESA_ANDES,
                'nombre' => 'Agencia de prueba · Andes',
                'slug' => 'agencia-de-prueba-andes',
                'idioma' => 'es',
                'color_primario' => '#1d4ed8',
                'tipo' => 'agencia_viajes',
                'descripcion' => 'Organización ficticia para probar el aislamiento entre empresas en desarrollo local.',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        $passwordHash = Hash::make('password');
        $usuarios = [
            [
                'id' => 1,
                'organizacion_id' => EmpresaSeeder::ORGANIZACION_ID,
                'nombre' => 'Operador',
                'apellido' => 'Demo',
                'email' => 'operador@tourismcloud.test',
                'password' => $passwordHash,
                'rol' => 'operador_turistico',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 2,
                'organizacion_id' => EmpresaSeeder::ORGANIZACION_ID,
                'nombre' => 'Proveedor',
                'apellido' => 'Demo',
                'email' => 'proveedor@tourismcloud.test',
                'password' => $passwordHash,
                'rol' => 'proveedor',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 3,
                'organizacion_id' => EmpresaSeeder::ORGANIZACION_ID,
                'nombre' => 'Admin',
                'apellido' => 'Demo',
                'email' => 'admin@tourismcloud.test',
                'password' => $passwordHash,
                'rol' => 'administrador',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 4,
                'organizacion_id' => null,
                'nombre' => 'Turista',
                'apellido' => 'Demo',
                'email' => 'turista@tourismcloud.test',
                'password' => $passwordHash,
                'rol' => 'turista',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 5,
                'organizacion_id' => null,
                'nombre' => 'Valeria',
                'apellido' => 'Demo',
                'email' => 'valeria@tourismcloud.test',
                'password' => $passwordHash,
                'rol' => 'turista',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 6,
                'organizacion_id' => null,
                'nombre' => 'Sofía',
                'apellido' => 'Morales',
                'email' => 'sofia@tourismcloud.test',
                'password' => $passwordHash,
                'rol' => 'turista',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 7,
                'organizacion_id' => self::EMPRESA_ANDES,
                'nombre' => 'Carlos',
                'apellido' => 'Prueba',
                'email' => 'carlos.guia@tourismcloud.test',
                'password' => $passwordHash,
                'rol' => 'operador_turistico',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 8,
                'organizacion_id' => self::EMPRESA_ANDES,
                'nombre' => 'Elena',
                'apellido' => 'Prueba',
                'email' => 'elena.proveedor@tourismcloud.test',
                'password' => $passwordHash,
                'rol' => 'proveedor',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 9,
                'organizacion_id' => null,
                'nombre' => 'Plataforma',
                'apellido' => 'Demo',
                'email' => 'plataforma@tourismcloud.test',
                'password' => $passwordHash,
                'rol' => 'administrador_plataforma',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        DB::transaction(function () use ($organizaciones, $usuarios): void {
            DB::statement('LOCK TABLE organizaciones, usuarios IN SHARE ROW EXCLUSIVE MODE');

            if (! DB::table('organizaciones')->where('id', EmpresaSeeder::ORGANIZACION_ID)->exists()) {
                throw new RuntimeException('Ejecuta EmpresaSeeder antes: las cuentas demo pertenecen a la organización de la empresa.');
            }

            $this->insertarConIdFijo('organizaciones', 'nombre', $organizaciones);
            $this->retirarProveedorDePruebaSur();
            $this->insertarConIdFijo('usuarios', 'email', $usuarios);
        });
    }

    /**
     * Las bases locales anteriores a los roles por empresa tenían una tercera organización de prueba
     * («Proveedor de prueba · Sur») sin catálogo: su proveedora pasa a la agencia Andes y se elimina.
     */
    private function retirarProveedorDePruebaSur(): void
    {
        $sur = DB::table('organizaciones')->where('id', 3)->where('nombre', 'Proveedor de prueba · Sur')->value('id');

        if ($sur === null) {
            return;
        }

        DB::table('usuarios')->where('organizacion_id', $sur)->where('email', 'elena.proveedor@tourismcloud.test')
            ->update(['organizacion_id' => self::EMPRESA_ANDES, 'updated_at' => now()]);

        if (! DB::table('usuarios')->where('organizacion_id', $sur)->exists()) {
            DB::table('organizaciones')->where('id', $sur)->delete();
        }
    }
}
