<?php

namespace App\Queries\Usuarios;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class GetAllUsuarios
{
    /**
     * @return Collection<int, User>
     */
    public function handle(): Collection
    {
        return User::query()
            ->with('roles:id,nombre')
            ->orderBy('name')
            ->get();
    }
}
