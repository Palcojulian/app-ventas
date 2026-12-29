<?php

namespace Database\Factories;

use App\Models\Compra;
use App\Models\Proveedor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Compra>
 */
class CompraFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_proveedor' => Proveedor::factory(),
            'total' => 0,
            'estado' => 'pendiente',
        ];
    }

    public function completada(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'completado',
        ]);
    }
}
