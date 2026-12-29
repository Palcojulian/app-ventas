<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Venta;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Venta>
 */
class VentaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'numero_factura' => 'FACT-'.str_pad((string) fake()->unique()->numberBetween(1, 99_999_999), 8, '0', STR_PAD_LEFT),
            'id_cliente' => User::factory(),
            'subtotal' => 0,
            'impuestos' => 0,
            'descuento' => 0,
            'total' => 0,
            'metodo_pago' => 'efectivo',
            'estado' => 'pendiente',
            'id_usuario' => User::factory(),
        ];
    }

    public function completada(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'completado',
        ]);
    }

    public function cancelada(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'cancelado',
        ]);
    }
}
