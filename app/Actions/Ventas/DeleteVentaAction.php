<?php

namespace App\Actions\Ventas;

use App\Models\Venta;
use App\Services\Inventario\StockVentaService;
use Illuminate\Support\Facades\DB;

class DeleteVentaAction
{
    public function __construct(
        private StockVentaService $stockVentaService
    ) {}

    public function handle(int $id_venta, int $idUsuario): void
    {
        DB::transaction(function () use ($id_venta, $idUsuario) {
            $venta = Venta::query()->lockForUpdate()->findOrFail($id_venta);

            if ($venta->estado === 'completado') {
                $this->stockVentaService->devolver(
                    $venta,
                    $idUsuario,
                    'Venta #'.$venta->numero_factura.' - Eliminada'
                );
            }

            $venta->delete();
        });
    }
}
