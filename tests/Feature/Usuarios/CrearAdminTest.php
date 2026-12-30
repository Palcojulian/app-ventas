<?php

use App\Models\User;

it('crea el administrador inicial', function () {
    $this->artisan('usuarios:crear-admin', ['email' => 'admin@example.com'])
        ->expectsQuestion('Nombre', 'Administrador')
        ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'clave-segura')
        ->expectsQuestion('Repite la contraseña', 'clave-segura')
        ->assertSuccessful();

    expect(User::query()->where('email', 'admin@example.com')->sole()->hasRole('admin'))->toBeTrue();
});

it('no crea el administrador si las contraseñas no coinciden', function () {
    $this->artisan('usuarios:crear-admin', ['email' => 'admin@example.com'])
        ->expectsQuestion('Nombre', 'Administrador')
        ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'clave-segura')
        ->expectsQuestion('Repite la contraseña', 'otra-clave')
        ->assertFailed();

    expect(User::query()->where('email', 'admin@example.com')->exists())->toBeFalse();
});

it('convierte en administrador a un usuario existente conservando sus roles', function () {
    $usuario = User::factory()->create();
    $usuario->sincronizarRoles(['vendedor']);

    $this->artisan('usuarios:crear-admin', ['email' => $usuario->email])->assertSuccessful();

    expect($usuario->hasRole('admin'))->toBeTrue()
        ->and($usuario->hasRole('vendedor'))->toBeTrue();
});
