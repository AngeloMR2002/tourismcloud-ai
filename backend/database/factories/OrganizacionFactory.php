<?php

namespace Database\Factories;

use App\Modules\Usuarios\Models\Organizacion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organizacion>
 */
class OrganizacionFactory extends Factory
{
    protected $model = Organizacion::class;

    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->company(),
            'slug' => fn (array $atributos) => Str::slug($atributos['nombre']).'-'.Str::lower(Str::random(4)),
            'tipo' => 'agencia_viajes',
            'descripcion' => null,
            'estado' => 'activo',
        ];
    }

    public function inactiva(): static
    {
        return $this->state(['estado' => 'inactivo']);
    }
}
