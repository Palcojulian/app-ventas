<?php

namespace App\Actions\Usuarios;

use App\Models\LogSistema;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateUsuarioAction
{
    /**
     * @param  array{name: string, email: string, password: string, roles: list<string>}  $data
     * @param  int|null  $idAdministrador  Null cuando el usuario se crea desde la consola.
     */
    public function handle(array $data, ?int $idAdministrador = null): User
    {
        return DB::transaction(function () use ($data, $idAdministrador): User {
            $usuario = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
            ]);

            $usuario->sincronizarRoles($data['roles']);

            LogSistema::create([
                'id_usuario' => $idAdministrador ?? $usuario->id,
                'accion' => 'usuario_creado',
                'descripcion' => "Usuario #{$usuario->id} creado con roles: ".implode(', ', $data['roles']).'.',
            ]);

            return $usuario->load('roles:id,nombre');
        });
    }
}
