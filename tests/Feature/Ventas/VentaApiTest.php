<?php

use App\Models\DetalleVenta;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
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

it('asigna el cliente por defecto cuando no se indica ninguno', function () {
    Sanctum::actingAs(User::factory()->create());

    $producto = Producto::factory()->create(['stock_actual' => 10]);

    $this->postJson('/api/v1/ventas', [
        'estado' => 'completado',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 2],
        ],
    ])->assertCreated()->assertJsonPath('cliente.email', 'system@correo.com');

    expect(User::query()->where('email', 'system@correo.com')->count())->toBe(1);
});

it('no repite la venta al reintentar la misma operación', function () {
    Sanctum::actingAs(User::factory()->create());
    $producto = Producto::factory()->create(['stock_actual' => 2]);
    $datos = [
        'estado' => 'completado',
        'id_operacion' => fake()->uuid(),
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 2],
        ],
    ];

    $primera = $this->postJson('/api/v1/ventas', $datos)->assertCreated();
    $segunda = $this->postJson('/api/v1/ventas', $datos)->assertCreated();

    expect($segunda->json('id'))->toBe($primera->json('id'))
        ->and(Venta::count())->toBe(1)
        ->and($producto->fresh()->stock_actual)->toBe(0);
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

it('responde 422 al completar una venta pendiente sin stock suficiente', function () {
    Sanctum::actingAs(User::factory()->create());

    $producto = Producto::factory()->create(['stock_actual' => 1]);
    $venta = Venta::factory()->create();
    DetalleVenta::factory()->create([
        'id_venta' => $venta->id,
        'id_producto' => $producto->id,
        'cantidad' => 5,
    ]);

    $this->putJson('/api/v1/ventas/'.$venta->id, ['estado' => 'completado'])
        ->assertUnprocessable()
        ->assertJsonPath('error', 'stock_insuficiente');

    expect($venta->fresh()->estado)->toBe('pendiente');
});

it('exige autenticación para crear una venta', function () {
    $response = $this->postJson('/api/v1/ventas', []);

    $response->assertUnauthorized();
});
