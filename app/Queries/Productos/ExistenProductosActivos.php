<?php

namespace App\Queries\Productos;

use App\Models\Producto;

class ExistenProductosActivos
{
    public function handle(): bool
    {
        return Producto::query()->where('estado', 'activo')->exists();
    }
}
