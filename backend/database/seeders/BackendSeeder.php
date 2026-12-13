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

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('BackendSeeder solo carga cuentas de demostración en local y testing.');
        }

        $organizaciones = [
            [
                'id' => 2,
                'nombre' => 'Agencia de prueba · Andes',
                'tipo' => 'agencia_viajes',
                'descripcion' => 'Organización ficticia para probar el aislamiento entre empresas en desarrollo local.',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 3,
                'nombre' => 'Proveedor de prueba · Sur',
                'tipo' => 'proveedor_servicios',
                'descripcion' => 'Organización ficticia de proveedores para desarrollo local.',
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
                'organizacion_id' => 2,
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
                'organizacion_id' => 3,
                'nombre' => 'Elena',
                'apellido' => 'Prueba',
                'email' => 'elena.proveedor@tourismcloud.test',
                'password' => $passwordHash,
                'rol' => 'proveedor',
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
            $this->insertarConIdFijo('usuarios', 'email', $usuarios);
        });
    }
}
