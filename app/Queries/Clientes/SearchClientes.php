<?php

namespace App\Queries\Clientes;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class SearchClientes
{
    /**
     * @return Collection<int, User>
     */
    public function handle(string $termino, int $limite = 10): Collection
    {
        return User::query()
            ->where(function (Builder $query) use ($termino): void {
                $query->where('name', 'like', '%'.$termino.'%')
                    ->orWhere('email', 'like', '%'.$termino.'%');
            })
            ->orderBy('name')
            ->limit($limite)
            ->get();
    }
}
