# 07 — Pruebas

## Cómo ejecutar la suite

```bash
composer test
php artisan test --compact
php artisan test --compact --filter=nombreDeLaPrueba
php artisan test --compact tests/Feature/Bot
```

La suite usa `RefreshDatabase` en `tests/Feature`, por lo que cada prueba corre sobre una base de datos limpia.

## Cobertura

| Directorio | Pruebas | Qué cubre |
|---|---|---|
| `tests/Feature/Ventas` | 19 | Creación de ventas pendientes y completadas, precio de catálogo, impuestos y descuento, validación de stock con productos repetidos, numeración de facturas, transiciones de estado, eliminación y respuestas de la API (201, 422, 401) y reintento sin duplicar |
| `tests/Feature/Compras` | 5 | Compra pendiente, compra completada con ingreso de stock y actualización de costo, eliminación, movimientos de inventario y reintento sin duplicar |
| `tests/Feature/Productos` | 15 | Código de barras (búsqueda, similares, formatos, duplicados), importación desde Excel, código generado por categoría sin repeticiones, actualización parcial, eliminación, consulta por id y 404 |
| `tests/Feature/Categorias` | 11 | CRUD y eventos, filtro por estado, categorías base, prefijos únicos y rechazo del borrado con productos (409) |
| `tests/Feature/Usuarios` | 13 | Gestión de usuarios y roles, permisos, contraseñas y sesiones, ausencia de registro público y comando `usuarios:crear-admin` |
| `tests/Feature/Bot` | 54 | Vinculación, webhook y flujos del bot |
| Ejemplos de Laravel | 2 | `ExampleTest` de feature y de unit |
| **Total** | **119** | |

Se cuentan las pruebas definidas; las que usan datasets se ejecutan una vez por cada caso.

### Pruebas del bot

| Archivo | Qué cubre |
|---|---|
| `BotVinculoApiTest` | Generación de código y su hash, reemplazo del código anterior, rechazo por rol, autenticación, listado y eliminación solo de vínculos propios |
| `TelegramWebhookTest` | Secreto inválido o sin configurar (403), actualización válida (job despachado), actualización duplicada (un solo job), payload sin `update_id` (400) y ausencia de middleware de sesión y CSRF |
| `TelegramBotTest` | Chat no vinculado, vinculación con código válido, código inválido y bloqueo por intentos, invalidación del código anterior, chat ya vinculado, usuario sin permisos, grupos, menú, `/cancelar`, consulta de stock, costo solo para admin, listado y detalle de ventas, registro de venta con precio de catálogo, doble confirmación, cliente por defecto, solo pago en efectivo, límite de cantidad según el stock, stock agotado antes de confirmar y cancelación |
| `TelegramFotoTest` | Venta desde una foto, carrito conservado, ids desconocidos, consulta de stock, fallos de descarga y de Gemini, falta de clave, chat no vinculado y foto durante la confirmación |

Las pruebas del bot usan `Http::fake()` para interceptar las llamadas a las API de Telegram y Gemini. Los helpers de `tests/Pest.php` arman actualizaciones de mensaje y de callback, ejecutan el handler y leen los mensajes y teclados enviados.

## Requisitos del entorno

| Requisito | Detalle |
|---|---|
| Dependencias de desarrollo | Pest, PHPUnit, Faker, Mockery y Pint. El contenedor instala con `composer install --no-dev`, así que hay que instalarlas aparte para poder correr las pruebas. |
| Base de datos de pruebas | `phpunit.xml` usa SQLite en memoria. Requiere la extensión `pdo_sqlite`. Si no está disponible, se puede apuntar a una base MySQL de pruebas cambiando las variables `DB_*` de `phpunit.xml`. |
| `APP_KEY` | `phpunit.xml` define una clave solo para pruebas, para no depender del `.env`. |

## Verificación realizada

La implementación inicial del bot se verificó con una copia de trabajo del proyecto, con las dependencias de desarrollo instaladas, apuntando a una base de datos de pruebas separada (`app_ventas_test`) en MySQL. La base de datos de desarrollo (`app_ventas`) no se modificó. El resultado fue de 60 pruebas y 177 aserciones en verde, y Pint sin cambios pendientes sobre los archivos modificados.

Las pruebas añadidas o modificadas después (usuarios, categorías, códigos de producto, stock de ventas pendientes, doble confirmación, comandos del bot, cliente por defecto y fotos) **todavía no se han ejecutado con Pest**. Ese comportamiento se comprobó con scripts contra la aplicación real y una base SQLite temporal. Pint tampoco se ha pasado sobre esos cambios.
