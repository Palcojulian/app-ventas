<?php

namespace App\Actions\Ventas;

use App\Actions\Usuarios\ObtenerClientePorDefectoAction;
use App\Exceptions\StockInsuficienteException;
use App\Models\DetalleVenta;
use App\Models\Producto;
use App\Models\Venta;
use App\Services\Inventario\MovimientoInventarioService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateVentaAction
{
    public function __construct(
        private MovimientoInventarioService $movimientoInventarioService,
        private ObtenerClientePorDefectoAction $obtenerClientePorDefecto,
    ) {}

    /**
     * Si la venta trae un id_operacion ya registrado, devuelve la original sin volver a mover el stock.
     */
    public function handle(array $data, int $idUsuario): Venta
    {
        $idOperacion = $data['id_operacion'] ?? null;
        $existente = $this->buscarOperacion($idOperacion);

        if ($existente !== null) {
            return $existente;
        }

        try {
            return $this->crear($data, $idUsuario);
        } catch (UniqueConstraintViolationException|StockInsuficienteException $e) {
            return $this->buscarOperacion($idOperacion) ?? throw $e;
        }
    }

    private function buscarOperacion(?string $idOperacion): ?Venta
    {
        return $idOperacion === null ? null : Venta::query()->where('id_operacion', $idOperacion)->first();
    }

    private function crear(array $data, int $idUsuario): Venta
    {
        return DB::transaction(function () use ($data, $idUsuario) {
            $estado = $data['estado'] ?? 'pendiente';
            $impuestos = $data['impuestos'] ?? 0;
            $descuento = $data['descuento'] ?? 0;

            $lineas = $this->prepararLineas($data['detalles'], $estado);
            $subtotal = array_sum(array_map(
                fn (array $linea): float => $linea['cantidad'] * $linea['precio_unitario'],
                $lineas
            ));

            $venta = Venta::create([
                'numero_factura' => 'TMP-'.Str::uuid()->toString(),
                'id_cliente' => $data['id_cliente'] ?? $this->obtenerClientePorDefecto->handle()->id,
                'subtotal' => $subtotal,
                'impuestos' => $impuestos,
                'descuento' => $descuento,
                'total' => $subtotal + $impuestos - $descuento,
                'metodo_pago' => $data['metodo_pago'] ?? null,
                'estado' => $estado,
                'id_usuario' => $idUsuario,
                'id_operacion' => $data['id_operacion'] ?? null,
            ]);

            $venta->update([
                'numero_factura' => 'FACT-'.str_pad((string) $venta->id, 8, '0', STR_PAD_LEFT),
            ]);

            foreach ($lineas as $linea) {
                DetalleVenta::create([
                    'id_venta' => $venta->id,
                    'id_producto' => $linea['producto']->id,
                    'cantidad' => $linea['cantidad'],
                    'precio_unitario' => $linea['precio_unitario'],
                    'total' => $linea['cantidad'] * $linea['precio_unitario'],
                ]);

                if ($estado === 'completado') {
                    $this->movimientoInventarioService->registrarMovimiento(
                        $linea['producto']->id,
                        'venta',
                        $linea['cantidad'],
                        $idUsuario,
                        'Salida inventario por venta #'.$venta->numero_factura
                    );

                    $linea['producto']->decrement('stock_actual', $linea['cantidad']);
                }
            }

            return $venta;
        });
    }

    /**
     * Resuelve los productos bloqueando sus filas y valida el stock requerido por la venta.
     *
     * @param  array<int, array<string, mixed>>  $detalles
     * @return array<int, array{producto: Producto, cantidad: int, precio_unitario: float}>
     */
    private function prepararLineas(array $detalles, string $estado): array
    {
        $cantidadesPorProducto = [];
        $idsProducto = [];

        foreach ($detalles as $detalle) {
            $idProducto = (int) $detalle['id_producto'];
            $idsProducto[$idProducto] = true;
            $cantidadesPorProducto[$idProducto] = ($cantidadesPorProducto[$idProducto] ?? 0) + (int) $detalle['cantidad'];
        }

        ksort($idsProducto);
        $productos = [];

        foreach (array_keys($idsProducto) as $idProducto) {
            $productos[$idProducto] = Producto::query()->lockForUpdate()->findOrFail($idProducto);
        }

        $lineas = [];

        foreach ($detalles as $detalle) {
            $idProducto = (int) $detalle['id_producto'];
            $producto = $productos[$idProducto];
            $cantidad = (int) $detalle['cantidad'];

            if ($estado === 'completado' && $producto->stock_actual < $cantidadesPorProducto[$idProducto]) {
                throw new StockInsuficienteException(
                    $producto->nombre,
                    $cantidadesPorProducto[$idProducto],
                    (int) $producto->stock_actual
                );
            }

            $lineas[] = [
                'producto' => $producto,
                'cantidad' => $cantidad,
                'precio_unitario' => isset($detalle['precio_unitario'])
                    ? (float) $detalle['precio_unitario']
                    : (float) $producto->precio_venta,
            ];
        }

        return $lineas;
    }
}
