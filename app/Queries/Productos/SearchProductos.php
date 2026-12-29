<?php

namespace App\Queries\Productos;

use App\Models\Producto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class SearchProductos
{
    /**
     * @return Collection<int, Producto>
     */
    public function handle(string $termino, int $limite = 10): Collection
    {
        return Producto::query()
            ->select('productos.*', 'c.nombre as categoria')
            ->join('categorias as c', 'c.id', '=', 'productos.id_categoria')
            ->where('productos.estado', 'activo')
            ->where(function (Builder $query) use ($termino): void {
                $query->where('productos.nombre', 'like', '%'.$termino.'%')
                    ->orWhere('productos.codigo', 'like', '%'.$termino.'%');
            })
            ->orderBy('productos.nombre')
            ->limit($limite)
            ->get();
    }
}
