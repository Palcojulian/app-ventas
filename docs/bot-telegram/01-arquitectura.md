# 01 — Arquitectura

## Recorrido de una actualización

Telegram entrega cada actualización una sola vez, ya sea por webhook o por polling. En ambos casos el camino es el mismo a partir del job.

```
Telegram
   │
   ├── POST /api/webhooks/telegram ──► TelegramWebhookController
   │        verifica el secreto, registra el update_id y responde 200
   │
   └── bot:polling ─────────────────► PollTelegramUpdates
            consulta getUpdates, registra el update_id y avanza el offset
                    │
                    ▼
        ProcessTelegramUpdate (cola)
            serializa los mensajes del mismo chat
                    │
                    ▼
        TelegramUpdateHandler
            valida chat privado, identidad y rol; enruta comandos y callbacks
                    │
                    ▼
        FlowRegistry ──► MenuFlow | ConsultarStockFlow | ListarVentasFlow | RegistrarVentaFlow
                    │
                    ▼
        Services existentes (VentaService) y queries
                    │
                    ▼
        TelegramClient ──► API de Telegram
```

## Entrada

| Pieza | Responsabilidad |
|---|---|
| `routes/webhooks.php` | Define `POST /api/webhooks/telegram` fuera del grupo `api`, con `throttle:bot-webhook`. No pasa por sesión ni CSRF porque es un endpoint de máquina a máquina. |
| `TelegramWebhookController` | Compara `X-Telegram-Bot-Api-Secret-Token` con `hash_equals`, registra el `update_id` para idempotencia, despacha el job y responde `{"ok": true}`. |
| `PollTelegramUpdates` (`bot:polling`) | Consulta `getUpdates` con espera larga, registra cada `update_id` y despacha el job. Guarda el offset en caché con la clave `bot:telegram:offset`. |
| `ActualizacionService` | Inserta en `bot_actualizaciones` y devuelve `false` si el `update_id` ya existía. También expone el último `update_id` y la limpieza por antigüedad. |

## Procesamiento

| Pieza | Responsabilidad |
|---|---|
| `ProcessTelegramUpdate` | Job en cola (`$tries = 5`, `$timeout = 55`). Usa `WithoutOverlapping` con la clave `telegram:{from.id}`, de modo que los mensajes de un mismo chat se procesan en orden. |
| `TelegramUpdateHandler` | Extrae `message` o `callback_query`; rechaza grupos y contenido que no sea texto o foto; resuelve la identidad; verifica el rol; enruta comandos, texto libre, fotos y callbacks. |
| `IdentityResolver` | Busca el `VinculoBot` por canal y `external_id`, y actualiza `username` y `ultimo_uso_en` con un mínimo de cinco minutos entre escrituras. |
| `VinculoService` | Genera códigos de vinculación, lista y elimina vínculos, y valida el código recibido desde el chat. |
| `ConversationManager` | Crea, actualiza, expira y elimina sesiones. `consumirConfirmacion` bloquea la fila de sesión, valida el token y la elimina en una sola transacción. |
| `FotoProductoService` | Descarga la foto de Telegram, limita los envíos a 15 por minuto y pide a `IdentificadorProductos` los productos reconocidos. |
| `IdentificadorProductos` | En `app/Services/Productos`. Envía la foto y el catálogo activo a la API Interactions de Gemini y descarta los ids que no estén en el catálogo. |
| `BotContext` | Datos inmutables del mensaje en curso: canal, chat, `external_id`, usuario, `username`, `message_id` y `callback_id`. |

## Flujos

Todos extienden `BotFlow`, que aporta `responder()` (envía o edita el mensaje), el truncado a 4000 caracteres y el formato de dinero.

| Flujo | Prefijo de callbacks | Estado que guarda |
|---|---|---|
| `MenuFlow` | `menu:` | Ninguno |
| `ConsultarStockFlow` | `stock:` | Paso de búsqueda |
| `ListarVentasFlow` | `ventas:` | Página y filtro de estado |
| `RegistrarVentaFlow` | `rv:` | Carrito, método de pago y token de confirmación |

`FlowRegistry` agrupa los tres flujos con estado y los resuelve por prefijo. El menú se maneja en `TelegramUpdateHandler` porque iniciar un flujo desde el menú y volver a él generaría una dependencia circular.

## Salida

`TelegramClient` llama a la API de Telegram con el facade `Http`, sin dependencias externas.

- `sendMessage` y `editMessageText` usan `parse_mode: HTML` y `disable_web_page_preview`.
- `answerCallbackQuery` se invoca al inicio de cada callback para quitar el indicador de carga del cliente.
- Los errores de red se registran sin la URL, para no exponer el token en el log.
- Si `TELEGRAM_BOT_TOKEN` no está configurado, lanza `RuntimeException`.

## Datos

| Tabla | Uso | Clave |
|---|---|---|
| `bot_vinculos` | Relación entre un usuario del sistema y un chat | Único por (`canal`, `external_id`) |
| `bot_codigos_vinculacion` | Códigos de un solo uso, guardados como hash SHA-256 | `codigo_hash` único |
| `bot_sesiones` | Estado de la conversación en curso | Único por (`canal`, `external_id`) |
| `bot_actualizaciones` | `update_id` ya procesados | Único por (`canal`, `update_id`) |
| `logs_sistema` | Auditoría de vinculaciones y ventas creadas desde el bot | — |

## Autorización

| Gate | Quién pasa | Dónde se usa |
|---|---|---|
| `bot.vincular` | Roles `admin` y `vendedor` | API de vinculación y cada mensaje del bot |
| `bot.ver-costos` | Rol `admin` | Detalle de stock |
| `usuarios.gestionar` | Rol `admin` | [API de usuarios](../README.md#usuarios-y-roles); no la usa el bot |

Están definidos en `AppServiceProvider::boot()` y usan `User::hasRole()` y `User::hasAnyRole()` sobre la relación `roles()`.

## Queries nuevas

| Query | Qué hace |
|---|---|
| `SearchProductos` | Productos activos por nombre o código, máximo 10, con el nombre de la categoría |
| `SearchClientes` | Usuarios por nombre o correo, máximo 10 |
| `GetVentasRecientes` | Ventas paginadas, ordenadas por `id` descendente, con filtro opcional por estado |

## Decisiones de diseño

- **El bot no duplica lógica de negocio.** Los flujos llaman a `VentaService` y validan con las reglas y mensajes de `StoreVentaRequest`.
- **El precio no viaja en el payload.** El bot omite `precio_unitario` y `CreateVentaAction` lo toma de `productos.precio_venta` dentro de la transacción.
- **El estado vive en base de datos, no en memoria.** Así sobrevive a reinicios del worker y permite la confirmación atómica.
- **El canal está parametrizado.** Las tablas tienen la columna `canal` y los services reciben el canal como argumento, para que agregar otro canal no requiera cambiar el esquema.
- **El webhook está fuera del grupo `api`.** Si el dominio público es un dominio con estado de Sanctum, el grupo `api` aplicaría sesión y CSRF a la petición de Telegram.
