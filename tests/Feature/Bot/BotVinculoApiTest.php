<?php

use App\Models\CodigoVinculacion;
use App\Models\Role;
use App\Models\User;
use App\Models\VinculoBot;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->vendedor = crearUsuarioBot('vendedor');
});

it('genera un código de vinculación para un vendedor', function () {
    Sanctum::actingAs($this->vendedor);

    $response = $this->postJson('/api/v1/bot/vinculos');

    $response->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonStructure(['data' => ['codigo', 'expira_en', 'bot_username', 'enlace']]);

    $codigo = $response->json('data.codigo');
    $registro = CodigoVinculacion::query()->where('id_usuario', $this->vendedor->id)->sole();

    expect($codigo)->toHaveLength(8)
        ->and($registro->codigo_hash)->toBe(hash('sha256', $codigo))
        ->and($registro->usado_en)->toBeNull();
});

it('reemplaza el código anterior sin usar al generar uno nuevo', function () {
    Sanctum::actingAs($this->vendedor);

    $this->postJson('/api/v1/bot/vinculos')->assertCreated();
    $this->postJson('/api/v1/bot/vinculos')->assertCreated();

    expect(CodigoVinculacion::query()->where('id_usuario', $this->vendedor->id)->count())->toBe(1);
});

it('rechaza a los usuarios sin rol admin o vendedor', function () {
    $usuario = User::factory()->create();
    $usuario->roles()->attach(Role::factory()->cliente()->create());
    Sanctum::actingAs($usuario);

    $this->postJson('/api/v1/bot/vinculos')->assertForbidden();
    $this->getJson('/api/v1/bot/vinculos')->assertForbidden();
});

it('exige autenticación para gestionar los vínculos', function () {
    $this->postJson('/api/v1/bot/vinculos')->assertUnauthorized();
    $this->getJson('/api/v1/bot/vinculos')->assertUnauthorized();
});

it('lista únicamente los vínculos propios', function () {
    Sanctum::actingAs($this->vendedor);
    vincularBot($this->vendedor, 1001);
    vincularBot(User::factory()->create(), 2002);

    $response = $this->getJson('/api/v1/bot/vinculos');

    $response->assertSuccessful()->assertJsonCount(1, 'data');
    expect($response->json('data.0.external_id'))->toBe('1001');
});

it('elimina un vínculo propio', function () {
    Sanctum::actingAs($this->vendedor);
    $vinculo = vincularBot($this->vendedor, 1001);

    $this->deleteJson('/api/v1/bot/vinculos/'.$vinculo->id)->assertSuccessful();

    expect(VinculoBot::count())->toBe(0);
});

it('no permite eliminar el vínculo de otro usuario', function () {
    Sanctum::actingAs($this->vendedor);
    $ajeno = vincularBot(User::factory()->create(), 2002);

    $this->deleteJson('/api/v1/bot/vinculos/'.$ajeno->id)->assertNotFound();

    expect(VinculoBot::count())->toBe(1);
});
