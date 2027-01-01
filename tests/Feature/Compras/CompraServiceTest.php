<?php

use App\Models\Compra;
use App\Models\DetalleCompra;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\User;
use App\Services\Compras\CompraService;

beforeEach(function () {
    $this->service = app(CompraService::class);
    $this->usuario = User::factory()->create();
    $this->proveedor = Proveedor::factory()->create();
});

it('crea una compra pendiente sin mover el stock', function () {
    $producto = Producto::factory()->create(['stock_actual' => 5, 'costo' => 1]);

    $compra = $this->service->create([
        'id_proveedor' => $this->proveedor->id,
        'estado' => 'pendiente',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 3, 'costo_unitario' => 12.5],
        ],
    ], $this->usuario->id);

    expect($compra->total)->toEqual(37.5)
        ->and($compra->detalleCompras)->toHaveCount(1);

    expect($producto->fresh()->stock_actual)->toBe(5)
        ->and(MovimientoInventario::count())->toBe(0);
});

it('crea una compra completada incrementando el stock y actualizando el costo', function () {
    $producto = Producto::factory()->create(['stock_actual' => 5, 'costo' => 1]);

    $compra = $this->service->create([
        'id_proveedor' => $this->proveedor->id,
        'estado' => 'completado',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 3, 'costo_unitario' => 12.5],
        ],
    ], $this->usuario->id);

    $producto->refresh();

    expect($compra->total)->toEqual(37.5)
        ->and($producto->stock_actual)->toBe(8)
        ->and($producto->costo)->toEqual(12.5)
        ->and(MovimientoInventario::query()->where('id_producto', $producto->id)->count())->toBe(1);
});

it('descuenta el stock al eliminar una compra completada', function () {
    $producto = Producto::factory()->create(['stock_actual' => 8]);
    $compra = Compra::factory()->completada()->create(['id_proveedor' => $this->proveedor->id]);
    DetalleCompra::factory()->create([
        'id_compra' => $compra->id,
        'id_producto' => $producto->id,
        'cantidad' => 3,
        'costo_unitario' => 12.5,
        'total' => 37.5,
    ]);

    $this->service->delete($compra->id, $this->usuario->id);

    expect(Compra::count())->toBe(0)
        ->and($producto->fresh()->stock_actual)->toBe(5);
});

it('registra en los movimientos el stock anterior y el nuevo', function () {
    $producto = Producto::factory()->create(['stock_actual' => 5]);
    $compra = $this->service->create([
        'id_proveedor' => $this->proveedor->id,
        'estado' => 'completado',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 3, 'costo_unitario' => 2],
        ],
    ], $this->usuario->id);

    $this->service->update($compra->id, ['estado' => 'cancelado'], $this->usuario->id);

    $movimientos = MovimientoInventario::query()->orderBy('id')->get(['stock_anterior', 'stock_nuevo'])->toArray();

    expect($movimientos)->toBe([
        ['stock_anterior' => 5, 'stock_nuevo' => 8],
        ['stock_anterior' => 8, 'stock_nuevo' => 5],
    ])->and($producto->fresh()->stock_actual)->toBe(5);
});

it('no repite la compra al reintentar la misma operación', function () {
    $producto = Producto::factory()->create(['stock_actual' => 5]);
    $datos = [
        'id_proveedor' => $this->proveedor->id,
        'estado' => 'completado',
        'id_operacion' => fake()->uuid(),
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 3, 'costo_unitario' => 2],
        ],
    ];

    $primera = $this->service->create($datos, $this->usuario->id);
    $segunda = $this->service->create($datos, $this->usuario->id);

    expect($segunda->id)->toBe($primera->id)
        ->and(Compra::count())->toBe(1)
        ->and($producto->fresh()->stock_actual)->toBe(8);
});
