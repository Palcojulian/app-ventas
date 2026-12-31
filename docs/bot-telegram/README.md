# Bot de Telegram

El bot permite al personal interno (roles `admin` y `vendedor`) consultar el stock y las ventas, y registrar ventas desde un chat privado de Telegram. Es un segundo consumidor de la API: usa los mismos services, actions y reglas de validación que el cliente web.

## Alcance

| Puede | No puede |
|---|---|
| Consultar stock por nombre, código o foto | Actualizar o eliminar registros |
| Listar ventas recientes, filtrarlas y ver su detalle | Cambiar precios ni ningún dato de productos |
| Registrar una venta con los precios de catálogo, escribiendo los productos o enviando su foto | Registrar compras, categorías o proveedores |
| Registrar ventas completadas, en efectivo y al cliente por defecto | Aplicar impuestos o descuentos |

Los precios de venta siempre salen de `productos.precio_venta`. Cualquier cambio de precio se hace desde el cliente web.

## Puesta en marcha en seis pasos

1. Crear el bot en [BotFather](https://t.me/BotFather) y copiar el token.
2. Agregar al `.env`: `TELEGRAM_BOT_TOKEN`, `TELEGRAM_WEBHOOK_SECRET` y `TELEGRAM_BOT_USERNAME`.
3. Reiniciar el contenedor (`docker compose up -d --build`): aplica las migraciones y levanta el worker de cola.
4. En desarrollo, ejecutar `php artisan bot:polling`. En producción, con HTTPS público: `php artisan bot:webhook:set https://tu-dominio/api/webhooks/telegram`.
5. Crear el primer administrador con `php artisan usuarios:crear-admin {email}`. Desde la sección **Usuarios** del cliente web, asigna el rol `vendedor` a quienes usarán el bot.
6. Cada usuario genera su código en **Ver perfil** del cliente web (`POST /api/v1/bot/vinculos`) y lo envía al bot con `/vincular CODIGO`.

El detalle está en [Instalación y operación](02-instalacion-y-operacion.md).

## Documentos

| Documento | Contenido |
|---|---|
| [01 — Arquitectura](01-arquitectura.md) | Componentes, recorrido de una actualización, tablas y decisiones de diseño |
| [02 — Instalación y operación](02-instalacion-y-operacion.md) | Variables de entorno, polling, webhook, cola, limpieza y problemas frecuentes |
| [03 — API de vinculación](03-api-de-vinculacion.md) | Contrato de los endpoints que consume el cliente web |
| [04 — Flujos del bot](04-flujos-del-bot.md) | Comandos, menús y máquina de estados del registro de venta |
| [05 — Seguridad](05-seguridad.md) | Secreto del webhook, idempotencia, roles, códigos de un solo uso y precios |
| [06 — Cambios en ventas](06-cambios-en-ventas.md) | Ajustes de la Fase 0 y su efecto en el cliente web |
| [07 — Pruebas](07-pruebas.md) | Cómo ejecutar la suite, qué cubre y condiciones del entorno |
| [08 — Pendientes](08-pendientes.md) | Decisiones abiertas y deuda conocida |

## Código relacionado

```
app/Console/Commands/Bot/        bot:polling, bot:webhook:set, bot:webhook:delete, bot:limpiar
app/Http/Controllers/Bot/        webhook de Telegram y API de vinculación
app/Jobs/Bot/                    ProcessTelegramUpdate
app/Services/Bot/                cliente de Telegram, sesión, identidad y flujos
app/Queries/                     SearchProductos, SearchClientes, GetVentasRecientes
app/Models/                      VinculoBot, CodigoVinculacion, SesionBot, ActualizacionBot
routes/webhooks.php              POST /api/webhooks/telegram
database/migrations/             tablas bot_vinculos, bot_codigos_vinculacion, bot_sesiones, bot_actualizaciones
tests/Feature/Bot/               pruebas del bot
```
