<?php

namespace Database\Factories;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<Usuario>
 */
class UserFactory extends Factory
{
    protected $model = Usuario::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            // El personal de una empresa siempre pertenece a una (CHECK chk_usuarios_rol_empresa).
            'organizacion_id' => fn (array $atributos) => in_array($atributos['rol'], Usuario::ROLES_DE_EMPRESA, true)
                ? Organizacion::query()->firstOrCreate(['nombre' => 'Empresa de prueba'], ['slug' => 'empresa-de-prueba', 'tipo' => 'agencia_viajes', 'estado' => 'activo'])->id
                : null,
            'nombre' => fake()->firstName(),
            'apellido' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'rol' => 'turista',
            'estado' => 'activo',
        ];
    }
}
