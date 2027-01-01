# 06 — Cambios en ventas

La Fase 0 ajustó la lógica de ventas antes de abrir el segundo canal. Estos cambios afectan también al cliente web.

## `CreateVentaAction`

| Antes | Ahora |
|---|---|
| Leía cada producto con `Producto::find()` | Bloquea las filas con `lockForUpdate()`, en orden ascendente de `id` para reducir bloqueos cruzados |
| No validaba el stock | Suma las cantidades por producto y, si el estado es `completado`, lanza `StockInsuficienteException` cuando no alcanzan |
| Exigía `precio_unitario` en cada detalle | Si no se envía, usa `productos.precio_venta` |
| Generaba la factura con `último id + 1` | Crea la venta con un valor temporal `TMP-{uuid}` y luego la actualiza a `FACT-{id con 8 dígitos}` |
| Registraba el movimiento después de descontar el stock | Registra el movimiento antes del descuento, con `stock_anterior` y `stock_nuevo` correctos |
| Instanciaba `MovimientoInventarioService` con `new` | Lo recibe por inyección de dependencias |

El número de factura mantiene el formato `FACT-00000001` y ahora coincide siempre con el `id` real de la venta, sin colisiones entre ventas simultáneas.

### Efecto en el cliente web

- Una venta `completado` sin stock suficiente ahora responde 422 en lugar de dejar el stock en negativo.
- Una venta `pendiente` sigue sin exigir stock.
- Si el cliente web envía `precio_unitario`, se respeta ese valor. Si deja de enviarlo, se usa el precio de catálogo.
- El registro en `movimientos_inventario` cambia: `stock_anterior` y `stock_nuevo` ahora reflejan el cambio real.

## `UpdateVentaAction` y `DeleteVentaAction`

Ambas usan `StockVentaService`, que bloquea los productos y registra el movimiento antes de cambiar el stock.

- Completar una venta pendiente valida el stock. Si no alcanza, `PUT /api/v1/ventas/{id}` responde 422 y la venta sigue pendiente.
- Anular, devolver a pendiente o eliminar una venta completada registra un movimiento `devolucion_venta` (entrada). Antes quedaba como `venta` (salida).

## `StockInsuficienteException`

`app/Exceptions/StockInsuficienteException.php` guarda el producto, la cantidad solicitada y la disponible. El mensaje es:

```
Cantidad disponible insuficiente para "Gaseosa 1.5L": se solicitan 5 y hay 1.
```

- `bootstrap/app.php` la convierte en respuesta JSON 422 para las rutas `api/*`:

  ```json
  {
    "success": false,
    "message": "Cantidad disponible insuficiente para \"Gaseosa 1.5L\": se solicitan 5 y hay 1.",
    "error": "stock_insuficiente"
  }
  ```

- `VentaController::store` y `VentaController::update` la vuelven a lanzar antes del `catch (Throwable $e)` genérico, para que no se transforme en un 500.

## `StoreVentaRequest`

`detalles.*.precio_unitario` pasó de `required|numeric|min:0` a `nullable|numeric|min:0`. Se eliminó el mensaje de campo obligatorio. El resto de las reglas no cambió.

## `GetProductoById`

Usaba `first()` con un tipo de retorno `Producto`, lo que provocaba un `TypeError` cuando el producto no existía. Ahora usa `firstOrFail()` y el controlador devuelve 404.

## `User`

Métodos para aplicar y asignar roles:

```php
$usuario->roles();                       // BelongsToMany con la tabla usuario_rol
$usuario->hasRole('admin');
$usuario->hasAnyRole(['admin', 'vendedor']);
$usuario->sincronizarRoles(['vendedor']); // reemplaza los roles actuales
```

## Otros ajustes

- `docker-compose.yml` incluye el servicio `queue`, que ejecuta `php artisan queue:work --tries=3 --timeout=60 --sleep=3`.
- `phpunit.xml` define una `APP_KEY` solo para pruebas, para que la suite no dependa del `.env`.
- `tests/Pest.php` activa `RefreshDatabase` en las pruebas de `tests/Feature`.
- Se crearon factories para `Categoria`, `Producto`, `Proveedor`, `Compra`, `DetalleCompra`, `Venta`, `DetalleVenta`, `MovimientoInventario` y `Role`.

## Lo que no cambió

- La autorización de ventas, compras, productos, categorías y proveedores sigue siendo la misma: cualquier usuario autenticado puede operar sobre cualquier registro.
