<?php

namespace Database\Factories;

use App\Models\Categoria;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Producto>
 */
class ProductoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'codigo' => strtoupper(fake()->unique()->bothify('??-####')),
            'nombre' => fake()->unique()->words(3, true),
            'descripcion' => fake()->sentence(),
            'id_categoria' => Categoria::factory(),
            'precio_venta' => fake()->randomFloat(2, 5, 500),
            'costo' => fake()->randomFloat(2, 1, 200),
            'stock_actual' => fake()->numberBetween(10, 100),
            'stock_minimo' => fake()->numberBetween(1, 5),
            'unidad_medida' => 'unidad',
            'estado' => 'activo',
        ];
    }

    public function sinStock(): static
    {
        return $this->state(fn (array $attributes): array => [
            'stock_actual' => 0,
        ]);
    }

    public function inactivo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'inactivo',
        ]);
    }
}
