<?php

namespace App\Actions\Compras;

use App\Models\Compra;
use App\Models\DetalleCompra;
use App\Models\Producto;
use App\Services\Inventario\StockCompraService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class CreateCompraAction
{
    public function __construct(
        private StockCompraService $stockCompraService
    ) {}

    /**
     * Si la compra trae un id_operacion ya registrado, devuelve la original sin volver a mover el stock.
     */
    public function handle(array $data, int $idUsuario): Compra
    {
        $idOperacion = $data['id_operacion'] ?? null;
        $existente = $this->buscarOperacion($idOperacion);

        if ($existente !== null) {
            return $existente;
        }

        try {
            return $this->crear($data, $idUsuario);
        } catch (UniqueConstraintViolationException $e) {
            return $this->buscarOperacion($idOperacion) ?? throw $e;
        }
    }

    private function buscarOperacion(?string $idOperacion): ?Compra
    {
        return $idOperacion === null ? null : Compra::query()->where('id_operacion', $idOperacion)->first();
    }

    private function crear(array $data, int $idUsuario): Compra
    {
        return DB::transaction(function () use ($data, $idUsuario): Compra {
            $total = 0;

            foreach ($data['detalles'] as $detalle) {
                $total += $detalle['cantidad'] * $detalle['costo_unitario'];
            }

            $compra = Compra::create([
                'id_proveedor' => $data['id_proveedor'],
                'total' => $total,
                'estado' => $data['estado'] ?? 'pendiente',
                'id_operacion' => $data['id_operacion'] ?? null,
            ]);

            foreach ($data['detalles'] as $detalle) {
                DetalleCompra::create([
                    'id_compra' => $compra->id,
                    'id_producto' => $detalle['id_producto'],
                    'cantidad' => $detalle['cantidad'],
                    'costo_unitario' => $detalle['costo_unitario'],
                    'total' => $detalle['cantidad'] * $detalle['costo_unitario'],
                ]);
            }

            if ($compra->estado === 'completado') {
                $this->stockCompraService->ingresar($compra, $idUsuario, 'Ingreso a inventario compra #'.$compra->id);

                foreach ($data['detalles'] as $detalle) {
                    Producto::query()->whereKey($detalle['id_producto'])->update(['costo' => $detalle['costo_unitario']]);
                }
            }

            return $compra;
        });
    }
}
