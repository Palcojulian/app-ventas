<?php

namespace App\Actions\Usuarios;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

class ObtenerClientePorDefectoAction
{
    public const EMAIL = 'system@correo.com';

    private const NOMBRE = 'systemcliente';

    /**
     * Devuelve el cliente al que se asignan las ventas sin cliente indicado y lo crea si falta.
     *
     * La contraseña es aleatoria: la cuenta no está pensada para iniciar sesión.
     */
    public function handle(): User
    {
        $cliente = User::query()->firstOrCreate(
            ['email' => self::EMAIL],
            ['name' => self::NOMBRE, 'password' => Str::random(40)]
        );

        if ($cliente->wasRecentlyCreated) {
            $rol = Role::query()->firstOrCreate(
                ['nombre' => 'cliente'],
                ['descripcion' => 'Cliente que puede realizar compras']
            );

            $cliente->roles()->syncWithoutDetaching([$rol->id]);
        }

        return $cliente;
    }
}
