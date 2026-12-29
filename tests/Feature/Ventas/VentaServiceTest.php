<?php

use App\Exceptions\StockInsuficienteException;
use App\Models\DetalleVenta;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Services\Ventas\VentaService;

beforeEach(function () {
    $this->service = app(VentaService::class);
    $this->usuario = User::factory()->create();
    $this->cliente = User::factory()->create();
});

it('crea una venta pendiente sin descontar stock', function () {
    $producto = Producto::factory()->create(['stock_actual' => 10, 'precio_venta' => 25.5]);

    $venta = $this->service->create([
        'id_cliente' => $this->cliente->id,
        'metodo_pago' => 'efectivo',
        'estado' => 'pendiente',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 2, 'precio_unitario' => 25.5],
        ],
    ], $this->usuario->id);

    expect($venta->numero_factura)->toBe('FACT-'.str_pad((string) $venta->id, 8, '0', STR_PAD_LEFT))
        ->and($venta->subtotal)->toEqual(51.0)
        ->and($venta->total)->toEqual(51.0)
        ->and($venta->id_usuario)->toBe($this->usuario->id)
        ->and($venta->detalleVentas)->toHaveCount(1);

    expect($producto->fresh()->stock_actual)->toBe(10)
        ->and(MovimientoInventario::count())->toBe(0);
});

it('crea una venta completada descontando stock y registrando el movimiento', function () {
    $producto = Producto::factory()->create(['stock_actual' => 10, 'precio_venta' => 25.5]);

    $this->service->create([
        'id_cliente' => $this->cliente->id,
        'estado' => 'completado',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 2, 'precio_unitario' => 25.5],
        ],
    ], $this->usuario->id);

    expect($producto->fresh()->stock_actual)->toBe(8);

    $movimiento = MovimientoInventario::query()->where('id_producto', $producto->id)->sole();

    expect($movimiento->tipo_movimiento)->toBe('venta')
        ->and($movimiento->cantidad)->toBe(2)
        ->and($movimiento->stock_anterior)->toBe(10)
        ->and($movimiento->stock_nuevo)->toBe(8)
        ->and($movimiento->id_usuario)->toBe($this->usuario->id);
});

it('usa el precio de venta del producto cuando no se envía precio unitario', function () {
    $producto = Producto::factory()->create(['stock_actual' => 10, 'precio_venta' => 40.0]);

    $venta = $this->service->create([
        'id_cliente' => $this->cliente->id,
        'estado' => 'pendiente',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 3],
        ],
    ], $this->usuario->id);

    $detalle = $venta->detalleVentas()->sole();

    expect($detalle->precio_unitario)->toEqual(40.0)
        ->and($detalle->total)->toEqual(120.0)
        ->and($venta->total)->toEqual(120.0);
});

it('suma impuestos y descuenta el descuento en el total', function () {
    $producto = Producto::factory()->create(['precio_venta' => 25.5]);

    $venta = $this->service->create([
        'id_cliente' => $this->cliente->id,
        'impuestos' => 13,
        'descuento' => 5,
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 2, 'precio_unitario' => 25.5],
        ],
    ], $this->usuario->id);

    expect($venta->subtotal)->toEqual(51.0)
        ->and($venta->impuestos)->toEqual(13.0)
        ->and($venta->descuento)->toEqual(5.0)
        ->and($venta->total)->toEqual(59.0);
});

it('rechaza una venta completada sin stock suficiente', function () {
    $producto = Producto::factory()->create(['stock_actual' => 1, 'precio_venta' => 10]);

    expect(fn () => $this->service->create([
        'id_cliente' => $this->cliente->id,
        'estado' => 'completado',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 2],
        ],
    ], $this->usuario->id))->toThrow(StockInsuficienteException::class);

    expect(Venta::count())->toBe(0)
        ->and($producto->fresh()->stock_actual)->toBe(1)
        ->and(MovimientoInventario::count())->toBe(0);
});

it('permite una venta pendiente aunque no haya stock', function () {
    $producto = Producto::factory()->sinStock()->create();

    $venta = $this->service->create([
        'id_cliente' => $this->cliente->id,
        'estado' => 'pendiente',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 5],
        ],
    ], $this->usuario->id);

    expect($venta->estado)->toBe('pendiente')
        ->and($producto->fresh()->stock_actual)->toBe(0);
});

it('suma las cantidades del mismo producto antes de validar el stock', function () {
    $producto = Producto::factory()->create(['stock_actual' => 5]);

    expect(fn () => $this->service->create([
        'id_cliente' => $this->cliente->id,
        'estado' => 'completado',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 3],
            ['id_producto' => $producto->id, 'cantidad' => 3],
        ],
    ], $this->usuario->id))->toThrow(StockInsuficienteException::class);

    expect($producto->fresh()->stock_actual)->toBe(5);
});

it('descuenta el stock total cuando el mismo producto se repite', function () {
    $producto = Producto::factory()->create(['stock_actual' => 10]);

    $this->service->create([
        'id_cliente' => $this->cliente->id,
        'estado' => 'completado',
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 2],
            ['id_producto' => $producto->id, 'cantidad' => 3],
        ],
    ], $this->usuario->id);

    expect($producto->fresh()->stock_actual)->toBe(5)
        ->and(DetalleVenta::count())->toBe(2);
});

it('genera números de factura consecutivos', function () {
    $producto = Producto::factory()->create();

    $datos = [
        'id_cliente' => $this->cliente->id,
        'detalles' => [
            ['id_producto' => $producto->id, 'cantidad' => 1],
        ],
    ];

    $primera = $this->service->create($datos, $this->usuario->id);
    $segunda = $this->service->create($datos, $this->usuario->id);

    expect($primera->numero_factura)->toBe('FACT-'.str_pad((string) $primera->id, 8, '0', STR_PAD_LEFT))
        ->and($segunda->numero_factura)->toBe('FACT-'.str_pad((string) $segunda->id, 8, '0', STR_PAD_LEFT))
        ->and($segunda->id)->toBe($primera->id + 1);
});

it('descuenta el stock al completar una venta pendiente', function () {
    $producto = Producto::factory()->create(['stock_actual' => 10]);
    $venta = Venta::factory()->create([
        'id_cliente' => $this->cliente->id,
        'id_usuario' => $this->usuario->id,
    ]);
    DetalleVenta::factory()->create([
        'id_venta' => $venta->id,
        'id_producto' => $producto->id,
        'cantidad' => 4,
        'precio_unitario' => 10,
        'total' => 40,
    ]);

    $actualizada = $this->service->update($venta->id, ['estado' => 'completado'], $this->usuario->id);

    $movimiento = MovimientoInventario::query()->sole();

    expect($actualizada->estado)->toBe('completado')
        ->and($producto->fresh()->stock_actual)->toBe(6)
        ->and($movimiento->tipo_movimiento)->toBe('venta')
        ->and($movimiento->stock_anterior)->toBe(10)
        ->and($movimiento->stock_nuevo)->toBe(6);
});

it('no completa una venta pendiente sin stock suficiente', function () {
    $producto = Producto::factory()->create(['stock_actual' => 5]);
    $venta = Venta::factory()->create([
        'id_cliente' => $this->cliente->id,
        'id_usuario' => $this->usuario->id,
    ]);
    DetalleVenta::factory()->count(2)->create([
        'id_venta' => $venta->id,
        'id_producto' => $producto->id,
        'cantidad' => 3,
    ]);

    expect(fn () => $this->service->update($venta->id, ['estado' => 'completado'], $this->usuario->id))
        ->toThrow(StockInsuficienteException::class);

    expect($venta->fresh()->estado)->toBe('pendiente')
        ->and($producto->fresh()->stock_actual)->toBe(5)
        ->and(MovimientoInventario::count())->toBe(0);
});

it('devuelve el stock al cancelar una venta completada', function () {
    $producto = Producto::factory()->create(['stock_actual' => 6]);
    $venta = Venta::factory()->completada()->create([
        'id_cliente' => $this->cliente->id,
        'id_usuario' => $this->usuario->id,
    ]);
    DetalleVenta::factory()->create([
        'id_venta' => $venta->id,
        'id_producto' => $producto->id,
        'cantidad' => 4,
        'precio_unitario' => 10,
        'total' => 40,
    ]);

    $actualizada = $this->service->update($venta->id, ['estado' => 'cancelado'], $this->usuario->id);

    $movimiento = MovimientoInventario::query()->sole();

    expect($actualizada->estado)->toBe('cancelado')
        ->and($producto->fresh()->stock_actual)->toBe(10)
        ->and($movimiento->tipo_movimiento)->toBe('devolucion_venta')
        ->and($movimiento->stock_anterior)->toBe(6)
        ->and($movimiento->stock_nuevo)->toBe(10);
});

it('devuelve el stock al eliminar una venta completada', function () {
    $producto = Producto::factory()->create(['stock_actual' => 6]);
    $venta = Venta::factory()->completada()->create([
        'id_cliente' => $this->cliente->id,
        'id_usuario' => $this->usuario->id,
    ]);
    DetalleVenta::factory()->create([
        'id_venta' => $venta->id,
        'id_producto' => $producto->id,
        'cantidad' => 4,
        'precio_unitario' => 10,
        'total' => 40,
    ]);

    $this->service->delete($venta->id, $this->usuario->id);

    expect(Venta::count())->toBe(0)
        ->and(DetalleVenta::count())->toBe(0)
        ->and($producto->fresh()->stock_actual)->toBe(10)
        ->and(MovimientoInventario::query()->sole()->stock_nuevo)->toBe(10);
});
