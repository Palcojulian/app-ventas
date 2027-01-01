<?php

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Sanctum::actingAs(User::factory()->create());
});

it('encuentra un producto por su código de barras', function () {
    $producto = Producto::factory()->create(['codigo_barras' => '7702001000012']);

    $this->getJson('/api/v1/productos/codigo-barras/7702001000012')
        ->assertSuccessful()
        ->assertJsonPath('producto.id', $producto->id)
        ->assertJsonPath('similares', []);
});

it('trata otra presentación como un producto distinto y la sugiere', function () {
    $producto = Producto::factory()->create(['codigo_barras' => '7702001000012']);
    Producto::factory()->create(['codigo_barras' => '4006381333931']);

    $this->getJson('/api/v1/productos/codigo-barras/7702001000029')
        ->assertSuccessful()
        ->assertJsonPath('producto', null)
        ->assertJsonCount(1, 'similares')
        ->assertJsonPath('similares.0.id', $producto->id);
});

it('reconoce el mismo código en formato UPC-A y EAN-13', function () {
    $categoria = Categoria::factory()->create();

    $this->postJson('/api/v1/productos', [
        'nombre' => 'Importado',
        'id_categoria' => $categoria->id,
        'precio_venta' => 5,
        'codigo_barras' => '036000291452',
    ])->assertCreated()->assertJsonPath('codigo_barras', '0036000291452');

    $this->getJson('/api/v1/productos/codigo-barras/036000291452')->assertJsonPath('producto.nombre', 'Importado');
    $this->getJson('/api/v1/productos/codigo-barras/0036000291452')->assertJsonPath('producto.nombre', 'Importado');
});

it('rechaza códigos de barras no válidos', function (string $codigo) {
    $producto = Producto::factory()->create();

    $this->getJson('/api/v1/productos/codigo-barras/'.$codigo)->assertUnprocessable();
    $this->putJson('/api/v1/productos/'.$producto->id, ['codigo_barras' => $codigo])->assertUnprocessable();
})->with([
    'dígito de control incorrecto' => '7702001000016',
    'incompleto' => '77020010',
    'con letras' => 'ABC1234567890',
]);

it('no permite repetir el código de barras en otro producto', function () {
    Producto::factory()->create(['codigo_barras' => '7702001000012']);
    $otro = Producto::factory()->create();

    $this->putJson('/api/v1/productos/'.$otro->id, ['codigo_barras' => '7702001000012'])->assertUnprocessable();
});

it('asocia, conserva y quita el código de barras de un producto', function () {
    $producto = Producto::factory()->create();
    $ruta = '/api/v1/productos/'.$producto->id;

    $this->putJson($ruta, ['codigo_barras' => '7702001000012'])->assertSuccessful();
    $this->putJson($ruta, ['nombre' => 'Otro nombre', 'codigo_barras' => '7702001000012'])->assertSuccessful();
    $this->putJson($ruta, ['precio_venta' => 9])->assertSuccessful();
    expect($producto->fresh()->codigo_barras)->toBe('7702001000012');

    $this->putJson($ruta, ['codigo_barras' => null])->assertSuccessful();
    expect($producto->fresh()->codigo_barras)->toBeNull();
});
