<?php

namespace App\Queries\Productos;

use App\Models\Producto;
use App\Services\Productos\CodigoBarras;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class GetProductoByCodigoBarras
{
    public function handle(string $codigo): ?Producto
    {
        return $this->consulta()->where('productos.codigo_barras', $codigo)->first();
    }

    /**
     * Productos activos que probablemente son del mismo fabricante.
     *
     * @return Collection<int, Producto>
     */
    public function similares(string $codigo, int $limite = 5): Collection
    {
        $prefijo = CodigoBarras::prefijoFabricante($codigo);

        if ($prefijo === null) {
            return new Collection;
        }

        return $this->consulta()
            ->where('productos.estado', 'activo')
            ->where('productos.codigo_barras', 'like', $prefijo.'%')
            ->where('productos.codigo_barras', '!=', $codigo)
            ->orderBy('productos.nombre')
            ->limit($limite)
            ->get();
    }

    private function consulta(): Builder
    {
        return Producto::query()
            ->select('productos.*', 'c.nombre as categoria')
            ->join('categorias as c', 'c.id', '=', 'productos.id_categoria');
    }
}
