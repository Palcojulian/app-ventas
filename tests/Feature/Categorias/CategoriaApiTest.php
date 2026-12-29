<?php

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Sanctum::actingAs(User::factory()->create());
});

it('incluye las categorías base', function () {
    expect(Categoria::query()->orderBy('id')->pluck('prefijo')->all())
        ->toBe(['DES', 'BEB', 'LAC', 'SNK', 'ASE']);
});

it('no duplica las categorías base si la migración se repite', function () {
    Categoria::query()->where('prefijo', 'BEB')->update(['prefijo' => 'BB']);
    Categoria::query()->where('prefijo', 'ASE')->delete();

    (require database_path('migrations/2026_12_29_230000_add_categorias_base.php'))->up();

    expect(Categoria::query()->orderBy('prefijo')->pluck('prefijo')->all())
        ->toBe(['ASE', 'BB', 'DES', 'LAC', 'SNK']);
});

it('rechaza un prefijo repetido sin distinguir mayúsculas', function () {
    $this->postJson('/api/v1/categorias', ['nombre' => 'Otras bebidas', 'prefijo' => ' beb '])
        ->assertUnprocessable()
        ->assertJsonPath('errores', 'Ya existe una categoría con ese prefijo.');
});

it('rechaza cambiar el prefijo por uno que ya existe', function () {
    $categoria = Categoria::factory()->create(['prefijo' => 'PRB']);

    $this->putJson("/api/v1/categorias/{$categoria->id}", ['prefijo' => 'BEB'])->assertUnprocessable();
});

it('permite editar una categoría antigua cuyo prefijo está repetido', function () {
    $categoria = Categoria::factory()->create(['prefijo' => 'BEB']);

    $this->putJson("/api/v1/categorias/{$categoria->id}", ['prefijo' => 'BEB', 'estado' => 'inactivo'])
        ->assertSuccessful()
        ->assertJsonPath('estado', 'inactivo');
});

it('no elimina una categoría con productos', function () {
    $producto = Producto::factory()->create();

    $this->deleteJson("/api/v1/categorias/{$producto->id_categoria}")->assertConflict();

    $this->assertModelExists($producto);
});

it('elimina una categoría sin productos', function () {
    $categoria = Categoria::factory()->create();

    $this->deleteJson("/api/v1/categorias/{$categoria->id}")->assertSuccessful();

    $this->assertModelMissing($categoria);
});
