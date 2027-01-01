<?php

namespace App\Services\Productos;

use App\Actions\Productos\CreateProductoAction;
use App\Actions\Productos\DeleteProductoAction;
use App\Actions\Productos\UpdateProductoAction;
use App\Imports\ProductosImport;
use App\Models\Categoria;
use App\Models\Producto;
use App\Queries\Productos\GetAllProductos;
use App\Queries\Productos\GetProductoByCodigoBarras;
use App\Queries\Productos\GetProductoById;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Exceptions\HttpResponseException;
use Maatwebsite\Excel\Facades\Excel;

class ProductoService
{
    public function __construct(
        private GetAllProductos $getAllProductos,
        private GetProductoById $getProductoById,
        private GetProductoByCodigoBarras $getProductoByCodigoBarras,
        private CreateProductoAction $createProductoAction,
        private UpdateProductoAction $updateProductoAction,
        private DeleteProductoAction $deleteProductoAction,
    ) {}

    public function getAll(?string $estado = null): Collection
    {
        return $this->getAllProductos->handle($estado);
    }

    public function getById(int $id)
    {
        return $this->getProductoById->handle($id);
    }

    /**
     * Busca por el código completo. Si no existe, sugiere productos que podrían ser del mismo fabricante.
     *
     * @return array{producto: Producto|null, similares: Collection<int, Producto>}
     */
    public function buscarPorCodigoBarras(string $codigo): array
    {
        $producto = $this->getProductoByCodigoBarras->handle($codigo);

        return [
            'producto' => $producto,
            'similares' => $producto === null
                ? $this->getProductoByCodigoBarras->similares($codigo)
                : new Collection,
        ];
    }

    public function create(array $data)
    {
        return $this->createProductoAction->handle($data);
    }

    public function update(int $id, array $data)
    {
        $producto = $this->getProductoById->handle($id);

        return $this->updateProductoAction->handle($producto, $data);
    }

    public function delete(int $id)
    {
        $producto = $this->getProductoById->handle($id);
        $this->deleteProductoAction->handle($producto);
    }

    public function importar($data): void
    {
        $this->asegurarCategoriasRegistradas();

        Excel::import(new ProductosImport, $data);
    }

    private function asegurarCategoriasRegistradas(): void
    {
        if (Categoria::query()->exists()) {
            return;
        }

        $mensaje = 'No existen categorías registradas. Registra al menos una categoría antes de cargar productos desde Excel.';

        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => 'Campos requeridos pendientes',
            'errores' => $mensaje,
        ], 422));
    }
}
