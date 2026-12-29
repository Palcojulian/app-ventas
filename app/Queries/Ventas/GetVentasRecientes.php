<?php

namespace App\Queries\Ventas;

use App\Models\Venta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class GetVentasRecientes
{
    public function handle(int $porPagina = 10, int $pagina = 1, ?string $estado = null): LengthAwarePaginator
    {
        return Venta::query()
            ->selectRaw('ventas.*, uc.name as cliente, ua.name as usuario_sistema')
            ->join('users as uc', 'uc.id', '=', 'ventas.id_cliente')
            ->join('users as ua', 'ua.id', '=', 'ventas.id_usuario')
            ->when($estado, fn (Builder $query, string $valor): Builder => $query->where('ventas.estado', $valor))
            ->orderByDesc('ventas.id')
            ->paginate(perPage: $porPagina, page: $pagina);
    }
}
