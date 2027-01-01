<?php

namespace App\Actions\Compras;

use App\Models\Compra;
use App\Services\Inventario\StockCompraService;
use Illuminate\Support\Facades\DB;

class DeleteCompraAction
{
    public function __construct(
        private StockCompraService $stockCompraService
    ) {}

    public function handle(int $id_compra, int $idUsuario): void
    {
        DB::transaction(function () use ($id_compra, $idUsuario) {
            $compra = Compra::query()->lockForUpdate()->findOrFail($id_compra);

            if ($compra->estado === 'completado') {
                $this->stockCompraService->retirar($compra, $idUsuario, 'Compra #'.$compra->id.' - Eliminada');
            }

            $compra->delete();
        });
    }
}
