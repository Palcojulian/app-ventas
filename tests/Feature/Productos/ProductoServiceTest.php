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

it('no repite códigos después de eliminar un producto', function () {
    $categoria = Categoria::factory()->create(['prefijo' => 'PRB']);
    $datos = ['id_categoria' => $categoria->id, 'precio_venta' => 2.5];

    $primero = $this->service->create([...$datos, 'nombre' => 'Uno']);
    $this->service->create([...$datos, 'nombre' => 'Dos']);
    $this->service->delete($primero->id);

    expect($this->service->create([...$datos, 'nombre' => 'Tres'])->codigo)->toBe('PRB-0003');
});

it('no repite códigos entre categorías antiguas con el mismo prefijo', function () {
    $categorias = Categoria::factory()->count(2)->create(['prefijo' => 'PRB']);

    $codigos = $categorias->map(fn (Categoria $categoria): string => $this->service->create([
        'nombre' => 'Producto',
        'id_categoria' => $categoria->id,
        'precio_venta' => 2.5,
    ])->codigo);

    expect($codigos->all())->toBe(['PRB-0001', 'PRB-0002']);
});
