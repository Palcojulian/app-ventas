<?php

use App\Models\Categoria;
use App\Models\Producto;
use App\Services\Productos\ProductoService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

beforeEach(function () {
    $this->service = app(ProductoService::class);
});

it('crea un producto con el código generado a partir de la categoría', function () {
    $categoria = Categoria::factory()->create(['prefijo' => 'BEB']);

    $producto = $this->service->create([
        'nombre' => 'Gaseosa 1.5L',
        'id_categoria' => $categoria->id,
        'precio_venta' => 2.5,
    ]);

    expect($producto->codigo)->toBe('BEB-0001')
        ->and($producto->estado)->toBe('activo')
        ->and($producto->stock_actual)->toBe(0);
});

it('actualiza un producto conservando los campos no enviados', function () {
    $producto = Producto::factory()->create([
        'nombre' => 'Nombre original',
        'precio_venta' => 10,
    ]);

    $actualizado = $this->service->update($producto->id, ['precio_venta' => 15]);

    expect($actualizado->nombre)->toBe('Nombre original')
        ->and($actualizado->precio_venta)->toEqual(15.0);
});

it('elimina un producto', function () {
    $producto = Producto::factory()->create();

    $this->service->delete($producto->id);

    expect(Producto::count())->toBe(0);
});

it('obtiene un producto por su id', function () {
    $producto = Producto::factory()->create();

    $encontrado = $this->service->getById($producto->id);

    expect($encontrado->id)->toBe($producto->id)
        ->and($encontrado->categoria)->toBe($producto->categoria->nombre);
});

it('lanza una excepción cuando el producto no existe', function () {
    expect(fn () => $this->service->getById(99999))
        ->toThrow(ModelNotFoundException::class);
});
