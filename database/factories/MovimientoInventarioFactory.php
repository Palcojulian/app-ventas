<?php

namespace Database\Factories;

use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MovimientoInventario>
 */
class MovimientoInventarioFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_producto' => Producto::factory(),
            'tipo_movimiento' => 'venta',
            'cantidad' => fake()->numberBetween(1, 10),
            'observacion' => fake()->sentence(),
            'stock_anterior' => fake()->numberBetween(10, 100),
            'stock_nuevo' => fn (array $attributes): int => $attributes['stock_anterior'] - $attributes['cantidad'],
            'id_usuario' => User::factory(),
        ];
    }
}
