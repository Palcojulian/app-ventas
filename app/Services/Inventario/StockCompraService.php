<?php

namespace App\Services\Inventario;

use App\Models\Compra;
use App\Models\Producto;

/**
 * Aplica al inventario el ingreso de una compra o su reversión.
 * Debe usarse dentro de una transacción.
 */
class StockCompraService
{
    public function __construct(
        private MovimientoInventarioService $movimientoInventarioService
    ) {}

    public function ingresar(Compra $compra, int $idUsuario, string $observacion): void
    {
        $this->aplicar($compra, 1, $idUsuario, $observacion);
    }

    public function retirar(Compra $compra, int $idUsuario, string $observacion): void
    {
        $this->aplicar($compra, -1, $idUsuario, $observacion);
    }

    /**
     * El movimiento se registra antes de cambiar el stock porque toma de él el valor anterior.
     */
    private function aplicar(Compra $compra, int $signo, int $idUsuario, string $observacion): void
    {
        $detalles = $compra->detalleCompras()->lockForUpdate()->get();
        $productos = Producto::query()
            ->whereIn('id', $detalles->pluck('id_producto')->unique())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($detalles as $detalle) {
            $cantidad = $signo * $detalle->cantidad;

            $this->movimientoInventarioService->registrarMovimiento(
                $detalle->id_producto,
                'compra',
                $cantidad,
                $idUsuario,
                $observacion
            );

            $productos->find($detalle->id_producto)->increment('stock_actual', $cantidad);
        }
    }
}
