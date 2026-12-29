<?php

namespace App\Actions\Usuarios;

use App\Models\LogSistema;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class UpdateUsuarioAction
{
    /**
     * @param  array{name: string, email: string, password?: string|null, roles: list<string>}  $data
     */
    public function handle(User $usuario, array $data, User $administrador): User
    {
        return DB::transaction(function () use ($usuario, $data, $administrador): User {
            $cambiaPassword = ! empty($data['password']);

            $usuario->fill([
                'name' => $data['name'],
                'email' => $data['email'],
            ]);

            if ($cambiaPassword) {
                $usuario->password = $data['password'];
            }

            $usuario->save();
            $usuario->sincronizarRoles($data['roles']);

            if ($cambiaPassword) {
                $this->cerrarSesiones($usuario, $administrador);
            }

            LogSistema::create([
                'id_usuario' => $administrador->id,
                'accion' => 'usuario_actualizado',
                'descripcion' => "Usuario #{$usuario->id} actualizado. Roles: ".implode(', ', $data['roles']).'.'
                    .($cambiaPassword ? ' Se cambió la contraseña.' : ''),
            ]);

            return $usuario->load('roles:id,nombre');
        });
    }

    /**
     * Revoca los tokens del usuario, salvo el que el administrador está usando si se edita a sí mismo.
     */
    private function cerrarSesiones(User $usuario, User $administrador): void
    {
        $tokenActual = $administrador->currentAccessToken();

        $usuario->tokens()
            ->when(
                $usuario->is($administrador) && $tokenActual instanceof PersonalAccessToken,
                fn (Builder $query): Builder => $query->whereKeyNot($tokenActual->getKey())
            )
            ->delete();
    }
}
