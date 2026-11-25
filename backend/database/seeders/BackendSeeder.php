<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class BackendSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('BackendSeeder solo carga cuentas de demostración en local y testing.');
        }

        $organizaciones = [
            [
                'id' => 1,
                'nombre' => 'Organización Principal',
                'tipo' => 'empresa_turismo',
                'descripcion' => 'Organización principal de prueba para desarrollo local.',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 2,
                'nombre' => 'Inka Expeditions Corp',
                'tipo' => 'agencia_viajes',
                'descripcion' => 'Operadora especializada en rutas andinas y turismo de aventura.',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 3,
                'nombre' => 'Arequipa Gastro & Tours SAC',
                'tipo' => 'proveedor_servicios',
                'descripcion' => 'Consorcio gastronómico y hotelero del sur del Perú.',
                'estado' => 'activo',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];

        $passwordHash = Hash::make('password');
        $usuarios = [
            [
                'id' => 1,
                'organizacion_id' => 1,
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
                'organizacion_id' => 1,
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
                'organizacion_id' => 1,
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
                'apellido' => 'Guía Andino',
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
                'apellido' => 'Restauradora',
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

            DB::table('organizaciones')->insertOrIgnore($organizaciones);
            $nombres = DB::table('organizaciones')->whereIn('id', array_column($organizaciones, 'id'))->pluck('nombre', 'id');
            foreach ($organizaciones as $organizacion) {
                if ($nombres->get($organizacion['id']) !== $organizacion['nombre']) {
                    throw new RuntimeException("El ID {$organizacion['id']} ya pertenece a otra organización.");
                }
            }

            DB::table('usuarios')->insertOrIgnore($usuarios);
            $emails = DB::table('usuarios')->whereIn('id', array_column($usuarios, 'id'))->pluck('email', 'id');
            foreach ($usuarios as $usuario) {
                if ($emails->get($usuario['id']) !== $usuario['email']) {
                    throw new RuntimeException("El ID o correo de la cuenta demo {$usuario['email']} está ocupado.");
                }
            }

            foreach (['organizaciones', 'usuarios'] as $tabla) {
                DB::statement("
                    SELECT setval(secuencia, GREATEST(pg_sequence_last_value(secuencia), maximo))
                    FROM (
                        SELECT pg_get_serial_sequence(?, 'id')::regclass AS secuencia, MAX(id) AS maximo
                        FROM {$tabla}
                    ) AS ids
                ", [$tabla]);
            }
        });
    }
}
