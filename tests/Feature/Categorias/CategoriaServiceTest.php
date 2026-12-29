<?php

use App\Events\Categorias\CategoriaActualizadaEvent;
use App\Events\Categorias\CategoriaCreadaEvent;
use App\Events\Categorias\CategoriaEliminadaEvent;
use App\Models\Categoria;
use App\Services\Categorias\CategoriaService;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->service = app(CategoriaService::class);
});

it('crea una categoría y dispara el evento', function () {
    Event::fake();

    $categoria = $this->service->create([
        'nombre' => 'Bebidas',
        'prefijo' => 'BEB',
    ]);

    expect($categoria->nombre)->toBe('Bebidas')
        ->and($categoria->estado)->toBe('activo');

    Event::assertDispatched(CategoriaCreadaEvent::class);
});

it('actualiza una categoría y dispara el evento', function () {
    Event::fake();

    $categoria = Categoria::factory()->create(['nombre' => 'Bebidas']);

    $actualizada = $this->service->update($categoria->id, ['nombre' => 'Bebidas frías']);

    expect($actualizada->nombre)->toBe('Bebidas frías');

    Event::assertDispatched(CategoriaActualizadaEvent::class);
});

it('elimina una categoría y dispara el evento', function () {
    Event::fake();

    $categoria = Categoria::factory()->create();

    $this->service->delete($categoria->id);

    expect(Categoria::count())->toBe(0);

    Event::assertDispatched(CategoriaEliminadaEvent::class);
});

it('lista las categorías filtrando por estado', function () {
    Categoria::factory()->create(['nombre' => 'Activa']);
    Categoria::factory()->inactiva()->create(['nombre' => 'Inactiva']);

    $activas = $this->service->getAll('activo');

    expect($activas)->toHaveCount(1)
        ->and($activas->first()->nombre)->toBe('Activa');
});
