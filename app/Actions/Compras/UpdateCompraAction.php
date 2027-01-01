<?php

namespace App\Actions\Compras;

use App\Models\Compra;
use App\Services\Inventario\StockCompraService;
use Illuminate\Support\Facades\DB;

class UpdateCompraAction
{
    public function __construct(
        private StockCompraService $stockCompraService
    ) {}

    public function handle(int $id_compra, array $data, int $idUsuario): Compra
    {
        return DB::transaction(function () use ($id_compra, $data, $idUsuario) {
            $compra = Compra::query()->lockForUpdate()->findOrFail($id_compra);
            $estadoAnterior = $compra->estado;
            $nuevoEstado = $data['estado'] ?? $compra->estado;

            $compra->update([
                'estado' => $nuevoEstado,
            ]);

            if ($estadoAnterior !== 'completado' && $nuevoEstado === 'completado') {
                $this->stockCompraService->ingresar($compra, $idUsuario, 'Compra #'.$compra->id.' - Completada');
            }

            if ($estadoAnterior === 'completado' && $nuevoEstado !== 'completado') {
                $this->stockCompraService->retirar(
                    $compra,
                    $idUsuario,
                    'Compra #'.$compra->id.' - '.ucfirst($nuevoEstado)
                );
            }

            return $compra->fresh();
        });
    }
}
