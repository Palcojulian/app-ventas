<?php

namespace App\Services\Usuarios;

use App\Actions\Usuarios\CreateUsuarioAction;
use App\Actions\Usuarios\UpdateUsuarioAction;
use App\Models\User;
use App\Queries\Usuarios\GetAllUsuarios;
use Illuminate\Database\Eloquent\Collection;

class UsuarioService
{
    public function __construct(
        private GetAllUsuarios $getAllUsuarios,
        private CreateUsuarioAction $createUsuarioAction,
        private UpdateUsuarioAction $updateUsuarioAction,
    ) {}

    public function getAll(): Collection
    {
        return $this->getAllUsuarios->handle();
    }

    public function create(array $data, User $administrador): User
    {
        return $this->createUsuarioAction->handle($data, $administrador->id);
    }

    public function update(int $id, array $data, User $administrador): User
    {
        return $this->updateUsuarioAction->handle(User::findOrFail($id), $data, $administrador);
    }
}
