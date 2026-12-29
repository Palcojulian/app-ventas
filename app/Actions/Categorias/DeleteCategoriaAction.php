<?php

namespace App\Actions\Categorias;

use App\Exceptions\CategoriaConProductosException;
use App\Models\Categoria;
use Illuminate\Support\Facades\DB;

class DeleteCategoriaAction
{
    /**
     * @throws CategoriaConProductosException
     */
    public function handle(Categoria $categoria): void
    {
        DB::transaction(function () use ($categoria): void {
            Categoria::query()->lockForUpdate()->findOrFail($categoria->id);

            if ($categoria->productos()->exists()) {
                throw new CategoriaConProductosException($categoria->nombre);
            }

            $categoria->delete();
        });
    }
}
