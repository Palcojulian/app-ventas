<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->sincronizarRoles(['admin']);
    $this->datos = [
        'name' => 'Ana Vendedora',
        'email' => 'ana@example.com',
        'password' => 'clave-segura',
        'roles' => ['vendedor'],
    ];
});

it('permite al administrador crear un usuario con roles', function () {
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/usuarios', $this->datos)
        ->assertCreated()
        ->assertJsonPath('roles.0.nombre', 'vendedor')
        ->assertJsonMissingPath('password');

    $usuario = User::query()->where('email', 'ana@example.com')->sole();

    expect($usuario->hasRole('vendedor'))->toBeTrue()
        ->and(Hash::check('clave-segura', $usuario->password))->toBeTrue();
});

it('lista los usuarios con sus roles', function () {
    Sanctum::actingAs($this->admin);

    $this->getJson('/api/v1/usuarios')
        ->assertSuccessful()
        ->assertJsonCount(2)
        ->assertJsonFragment(['email' => $this->admin->email])
        ->assertJsonFragment(['nombre' => 'admin']);
});

it('rechaza a quien no es administrador', function (array $roles) {
    $usuario = User::factory()->create();
    $usuario->sincronizarRoles($roles);
    Sanctum::actingAs($usuario);

    $this->getJson('/api/v1/usuarios')->assertForbidden();
    $this->postJson('/api/v1/usuarios', $this->datos)->assertForbidden();
    $this->putJson('/api/v1/usuarios/'.$usuario->id, [...$this->datos, 'roles' => ['admin']])->assertForbidden();

    expect($usuario->hasRole('admin'))->toBeFalse();
})->with([
    'vendedor' => [['vendedor']],
    'cliente' => [['cliente']],
    'sin rol' => [[]],
]);

it('exige autenticación', function () {
    $this->getJson('/api/v1/usuarios')->assertUnauthorized();
});

it('valida los datos del usuario', function (array $cambios) {
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/usuarios', [...$this->datos, ...$cambios])->assertUnprocessable();

    expect(User::query()->where('name', $this->datos['name'])->exists())->toBeFalse();
})->with([
    'sin roles' => [['roles' => []]],
    'rol desconocido' => [['roles' => ['root']]],
    'contraseña corta' => [['password' => 'corta']],
    'correo inválido' => [['email' => 'no-es-correo']],
]);

it('cambia los roles sin tocar la contraseña ni las sesiones', function () {
    Sanctum::actingAs($this->admin);
    $usuario = User::factory()->create();
    $usuario->sincronizarRoles(['cliente']);
    $usuario->createToken('auth-token');
    $hash = $usuario->fresh()->password;

    $this->putJson('/api/v1/usuarios/'.$usuario->id, [
        'name' => $usuario->name,
        'email' => $usuario->email,
        'roles' => ['vendedor'],
    ])->assertSuccessful();

    expect($usuario->roles()->pluck('nombre')->all())->toBe(['vendedor'])
        ->and($usuario->fresh()->password)->toBe($hash)
        ->and($usuario->tokens()->count())->toBe(1);
});

it('cierra las sesiones del usuario al cambiar su contraseña', function () {
    Sanctum::actingAs($this->admin);
    $usuario = User::factory()->create();
    $usuario->createToken('auth-token');

    $this->putJson('/api/v1/usuarios/'.$usuario->id, $this->datos)->assertSuccessful();

    expect($usuario->tokens()->count())->toBe(0)
        ->and(Hash::check('clave-segura', $usuario->fresh()->password))->toBeTrue();
});

it('impide que el administrador se quite su propio rol', function () {
    Sanctum::actingAs($this->admin);

    $this->putJson('/api/v1/usuarios/'.$this->admin->id, [
        'name' => $this->admin->name,
        'email' => $this->admin->email,
        'roles' => ['vendedor'],
    ])->assertUnprocessable();

    expect($this->admin->hasRole('admin'))->toBeTrue();
});

it('ya no permite el registro público', function () {
    $this->postJson('/api/auth/register', $this->datos)->assertNotFound();

    expect(User::query()->where('name', $this->datos['name'])->exists())->toBeFalse();
});

it('incluye los roles al iniciar sesión', function () {
    $this->admin->update(['password' => 'clave-segura']);

    $this->postJson('/api/auth/login', ['email' => $this->admin->email, 'password' => 'clave-segura'])
        ->assertSuccessful()
        ->assertJsonPath('data.user.roles.0.nombre', 'admin');
});
