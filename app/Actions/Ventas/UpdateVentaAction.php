<?php

namespace App\Actions\Ventas;

use App\Models\Venta;
use App\Services\Inventario\StockVentaService;
use Illuminate\Support\Facades\DB;

class UpdateVentaAction
{
    public function __construct(
        private StockVentaService $stockVentaService
    ) {}

    public function handle(int $id_venta, array $data, int $idUsuario): Venta
    {
        return DB::transaction(function () use ($id_venta, $data, $idUsuario) {
            $venta = Venta::query()->lockForUpdate()->findOrFail($id_venta);
            $estadoAnterior = $venta->estado;
            $nuevoEstado = $data['estado'] ?? $venta->estado;

            $venta->update([
                'estado' => $nuevoEstado,
                'metodo_pago' => $data['metodo_pago'] ?? $venta->metodo_pago,
            ]);

            if ($estadoAnterior !== 'completado' && $nuevoEstado === 'completado') {
                $this->stockVentaService->descontar(
                    $venta,
                    $idUsuario,
                    'Venta #'.$venta->numero_factura.' - Completada'
                );
            }

            if ($estadoAnterior === 'completado' && $nuevoEstado !== 'completado') {
                $this->stockVentaService->devolver(
                    $venta,
                    $idUsuario,
                    'Venta #'.$venta->numero_factura.' - '.ucfirst($nuevoEstado)
                );
            }

            return $venta->fresh();
        });
    }
}
