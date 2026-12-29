<?php

use App\Models\Producto;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('crea una venta sin enviar precio unitario usando el precio del producto', function () {
    Sanctum::actingAs(User::factory()->create());

    $producto = Producto::factory()->create(['precio_venta' => 30.0]);
    $cliente = User::factory()->create();

    $response = $this->postJson('/api/v1/ventas', [
        'id_cliente' => $cliente->id,
        'estado' => 'pendiente',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 2],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('total', 60)
        ->assertJsonPath('detalle_ventas.0.precio_unitario', 30);
});

it('responde 422 cuando no hay stock suficiente', function () {
    Sanctum::actingAs(User::factory()->create());

    $producto = Producto::factory()->create(['stock_actual' => 1]);
    $cliente = User::factory()->create();

    $response = $this->postJson('/api/v1/ventas', [
        'id_cliente' => $cliente->id,
        'estado' => 'completado',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 5],
        ],
    ]);

    $response->assertUnprocessable()
        ->assertJsonPath('error', 'stock_insuficiente');

    expect($producto->fresh()->stock_actual)->toBe(1);
});

it('exige autenticación para crear una venta', function () {
    $response = $this->postJson('/api/v1/ventas', []);

    $response->assertUnauthorized();
});
