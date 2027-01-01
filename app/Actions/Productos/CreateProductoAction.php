<?php

namespace App\Actions\Productos;

use App\Models\Categoria;
use App\Models\Producto;
use App\Services\Productos\CodigoBarras;
use Illuminate\Support\Facades\DB;

class CreateProductoAction
{
    public function handle(array $data): Producto
    {
        return DB::transaction(function () use ($data): Producto {
            $categoria = Categoria::query()->lockForUpdate()->findOrFail($data['id_categoria']);

            $data['codigo'] = $this->siguienteCodigo((string) $categoria->prefijo);
            $data['codigo_barras'] = CodigoBarras::normalizar((string) ($data['codigo_barras'] ?? ''));
            $data['estado'] = $data['estado'] ?? 'activo';

            return Producto::create($data)->refresh();
        });
    }

    /**
     * Continúa desde el número más alto ya usado con el prefijo, aunque se hayan
     * borrado productos o el prefijo se use en otra categoría.
     */
    private function siguienteCodigo(string $prefijo): string
    {
        $patron = '/^'.preg_quote($prefijo, '/').'-(\d+)$/iu';

        $ultimo = Producto::query()
            ->where('codigo', 'like', "{$prefijo}-%")
            ->pluck('codigo')
            ->map(fn (string $codigo): int => preg_match($patron, $codigo, $partes) === 1 ? (int) $partes[1] : 0)
            ->max() ?? 0;

        return "{$prefijo}-".str_pad((string) ($ultimo + 1), 4, '0', STR_PAD_LEFT);
    }
}
