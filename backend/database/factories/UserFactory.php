<?php

namespace Database\Factories;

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
            'organizacion_id' => null,
            'nombre'          => fake()->firstName(),
            'apellido'        => fake()->lastName(),
            'email'           => fake()->unique()->safeEmail(),
            'password'        => static::$password ??= Hash::make('password'),
            'rol'             => 'turista',
            'estado'          => 'activo',
        ];
    }
}
