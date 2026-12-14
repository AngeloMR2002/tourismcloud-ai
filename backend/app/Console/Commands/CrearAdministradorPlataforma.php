<?php

namespace App\Console\Commands;

use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Crea el administrador de la plataforma en cualquier entorno. Nunca lo crea un seeder con una
 * contraseña fija: la contraseña se escribe al ejecutar el comando o se genera y se muestra una vez.
 */
#[Signature('plataforma:crear-administrador {email : Correo del administrador de la plataforma} {--nombre=Administrador} {--apellido=Plataforma}')]
#[Description('Crea una cuenta de administrador de la plataforma (sin empresa)')]
class CrearAdministradorPlataforma extends Command
{
    public function handle(): int
    {
        $datos = [
            'email' => Str::lower(trim((string) $this->argument('email'))),
            'nombre' => trim((string) $this->option('nombre')),
            'apellido' => trim((string) $this->option('apellido')),
        ];

        $validacion = Validator::make($datos, [
            'email' => ['required', 'email', 'max:150', 'unique:usuarios,email'],
            'nombre' => ['required', 'string', 'max:100'],
            'apellido' => ['required', 'string', 'max:100'],
        ]);

        if ($validacion->fails()) {
            foreach ($validacion->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $generada = ! $this->input->isInteractive();
        $password = $generada ? Str::password(20) : (string) $this->secret('Contraseña (mínimo 8 caracteres)');

        if (! $generada && (strlen($password) < 8 || $password !== (string) $this->secret('Repite la contraseña'))) {
            $this->components->error('La contraseña debe tener al menos 8 caracteres y coincidir en ambas entradas.');

            return self::FAILURE;
        }

        Usuario::create([
            ...$datos,
            'organizacion_id' => null,
            'password' => Hash::make($password),
            'rol' => 'administrador_plataforma',
            'estado' => 'activo',
        ]);

        $this->components->info("Administrador de la plataforma creado: {$datos['email']}");

        if ($generada) {
            $this->components->warn('Contraseña generada (se muestra una sola vez; cámbiala al iniciar sesión):');
            $this->line($password);
        }

        return self::SUCCESS;
    }
}
