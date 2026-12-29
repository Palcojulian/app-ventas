<?php

namespace App\Queries\Productos;

use App\Models\Producto;

class GetProductoById
{
    public function handle(int $id): Producto
    {
        $producto = Producto::query()->selectRaw('
            productos.*, 
            c.nombre as categoria
        ')
            ->join('categorias as c', 'c.id', '=', 'productos.id_categoria')
            ->where('productos.id', '=', $id)->firstOrFail();

        return $producto;
    }
}
