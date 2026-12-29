# 08 — Pendientes

## Decisiones abiertas

Estas decisiones se tomaron con un valor por defecto para poder avanzar. Conviene confirmarlas o ajustarlas.

| Decisión | Valor actual | Dónde se cambia |
|---|---|---|
| ¿La validación de stock aplica también al cliente web? | Sí, en ambos canales | `CreateVentaAction::prepararLineas` |
| ¿Quiénes son los clientes seleccionables en el bot? | Cualquier usuario de `users` | `SearchClientes` |
| ¿El vendedor ve todas las ventas o solo las suyas? | Todas | `GetVentasRecientes` |
| Zona horaria de las fechas mostradas | UTC | `config/app.php` |

## Deuda conocida

| Tema | Descripción |
|---|---|
| `UpdateVentaAction` sin validación de stock | Completar una venta pendiente puede dejar el stock en negativo. Como el bot permite crear ventas pendientes sin stock, el riesgo es mayor que antes. |
| Movimientos de inventario inconsistentes | `UpdateVentaAction`, `DeleteVentaAction` y `CreateCompraAction` registran el movimiento después de modificar el stock, por lo que `stock_anterior` y `stock_nuevo` no reflejan el cambio real. |
| Código de producto | `CreateProductoAction` genera el código con `count() + 1` por categoría; tras borrar productos puede colisionar con el índice único. |
| Stock sin trazabilidad | `UpdateProductoAction` permite cambiar `stock_actual` directamente, sin generar un `MovimientoInventario`. |
| Eliminaciones físicas | No hay borrado lógico. El bot no elimina nada, pero la API sí. |
| Autorización de la API | No hay políticas por recurso: cualquier usuario autenticado puede operar sobre cualquier registro. |
| Regla con error de escritura | `StoreProductoRequest` usa `'codigo' => 'null|string|max:50|unique:productos,codigo'`; debería ser `nullable`. |
| `APP_KEY` vacío en `.env` | `GET /` y las peticiones con estado fallan con "No application encryption key has been specified". Se resuelve con `php artisan key:generate`. |
| 401 en la API | Las peticiones no autenticadas sin `Accept: application/json` devuelven 500 ("Route [login] not defined") en lugar de 401. |

## Operación pendiente

| Tarea | Detalle |
|---|---|
| Dominio con HTTPS | El webhook de Telegram lo exige. El polling funciona sin dominio, pero no es adecuado para producción. |
| Pantalla en el cliente web | Falta la pantalla "Vincular Telegram" que consuma `POST /api/v1/bot/vinculos`. El contrato está en [03 — API de vinculación](03-api-de-vinculacion.md). |
| Scheduler | `bot:limpiar` está programado a diario, pero el contenedor no ejecuta el scheduler. Hace falta `php artisan schedule:work` o un cron. |
| Pruebas en el proyecto | `vendor/` se instaló con `--no-dev`; hay que instalar las dependencias de desarrollo y contar con `pdo_sqlite` o una base MySQL de pruebas. |

## Mejoras posibles

- Notificaciones salientes: avisar por Telegram cuando se cree una venta o cuando un producto quede por debajo del stock mínimo, usando los eventos de dominio.
- Importación de productos desde Excel enviando el archivo al bot, reutilizando `ProductoService::importar`.
- Búsqueda de clientes filtrada por el rol `cliente`, si se decide que solo esos usuarios pueden figurar como clientes.
- Paginación en la búsqueda de productos cuando haya más de diez resultados.
