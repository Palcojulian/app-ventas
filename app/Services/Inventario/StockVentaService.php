<?php

namespace App\Services\Inventario;

use App\Exceptions\StockInsuficienteException;
use App\Models\DetalleVenta;
use App\Models\Producto;
use App\Models\Venta;
use Illuminate\Database\Eloquent\Collection;

/**
 * Aplica al inventario los cambios de estado de una venta existente.
 * Debe usarse dentro de una transacción.
 */
class StockVentaService
{
    public function __construct(
        private MovimientoInventarioService $movimientoInventarioService
    ) {}

    /**
     * @throws StockInsuficienteException
     */
    public function descontar(Venta $venta, int $idUsuario, string $observacion): void
    {
        $detalles = $this->bloquearDetalles($venta);
        $productos = $this->bloquearProductos($detalles);

        foreach ($productos as $producto) {
            $solicitado = (int) $detalles->where('id_producto', $producto->id)->sum('cantidad');

            if ($producto->stock_actual < $solicitado) {
                throw new StockInsuficienteException($producto->nombre, $solicitado, (int) $producto->stock_actual);
            }
        }

        foreach ($detalles as $detalle) {
            $this->movimientoInventarioService->registrarMovimiento(
                $detalle->id_producto,
                'venta',
                $detalle->cantidad,
                $idUsuario,
                $observacion
            );

            $productos->find($detalle->id_producto)->decrement('stock_actual', $detalle->cantidad);
        }
    }

    public function devolver(Venta $venta, int $idUsuario, string $observacion): void
    {
        $detalles = $this->bloquearDetalles($venta);
        $productos = $this->bloquearProductos($detalles);

        foreach ($detalles as $detalle) {
            $this->movimientoInventarioService->registrarMovimiento(
                $detalle->id_producto,
                'devolucion_venta',
                $detalle->cantidad,
                $idUsuario,
                $observacion
            );

            $productos->find($detalle->id_producto)->increment('stock_actual', $detalle->cantidad);
        }
    }

    /**
     * La lectura con bloqueo evita que MySQL fije una foto de los datos anterior al bloqueo de los productos.
     *
     * @return Collection<int, DetalleVenta>
     */
    private function bloquearDetalles(Venta $venta): Collection
    {
        return $venta->detalleVentas()->lockForUpdate()->get();
    }

    /**
     * @param  Collection<int, DetalleVenta>  $detalles
     * @return Collection<int, Producto>
     */
    private function bloquearProductos(Collection $detalles): Collection
    {
        return Producto::query()
            ->whereIn('id', $detalles->pluck('id_producto')->unique())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }
}
