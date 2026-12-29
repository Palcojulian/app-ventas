<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->unique()->word(),
            'descripcion' => fake()->sentence(),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes): array => [
            'nombre' => 'admin',
            'descripcion' => 'Administrador con acceso total al sistema',
        ]);
    }

    public function vendedor(): static
    {
        return $this->state(fn (array $attributes): array => [
            'nombre' => 'vendedor',
            'descripcion' => 'Vendedor que gestiona ventas y productos',
        ]);
    }

    public function cliente(): static
    {
        return $this->state(fn (array $attributes): array => [
            'nombre' => 'cliente',
            'descripcion' => 'Cliente que puede realizar compras',
        ]);
    }
}
