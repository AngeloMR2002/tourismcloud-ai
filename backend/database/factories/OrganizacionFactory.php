<?php

namespace Database\Factories;

use App\Modules\Usuarios\Models\Organizacion;
use App\Modules\Usuarios\Rules\RucValido;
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
            'ruc' => fn () => self::ruc(fake()->unique()->numerify('20########')),
            'slug' => fn (array $atributos) => Str::slug($atributos['nombre']).'-'.Str::lower(Str::random(4)),
            'tipo' => 'agencia_viajes',
            'descripcion' => null,
            'estado' => 'activo',
        ];
    }

    /** RUC con su dígito verificador correcto a partir de los 10 primeros dígitos. */
    public static function ruc(string $diezDigitos): string
    {
        return $diezDigitos.RucValido::digitoVerificador($diezDigitos);
    }

    public function pro(string $venceEl = '+1 month'): static
    {
        return $this->state(['plan' => 'pro', 'plan_vence_el' => now()->modify($venceEl)->toDateString()]);
    }

    public function inactiva(): static
    {
        return $this->state(['estado' => 'inactivo']);
    }
}
