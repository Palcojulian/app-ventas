# 05 — Seguridad

## Modelo

El webhook es un endpoint público: cualquiera puede enviarle peticiones. El chat es un canal no confiable: el número de Telegram solo identifica un chat, no un usuario del sistema. Por eso el bot exige dos cosas antes de mostrar cualquier dato:

1. Que el chat esté vinculado a un usuario mediante un código de un solo uso.
2. Que ese usuario tenga el rol `admin` o `vendedor`.

## Secreto del webhook

- Telegram envía el secreto en el header `X-Telegram-Bot-Api-Secret-Token`.
- `TelegramWebhookController` lo compara con `config('services.telegram.webhook_secret')` usando `hash_equals`.
- Si el secreto no está configurado, o no coincide, responde 403 y no registra ni despacha nada. El fallo es cerrado: sin secreto no hay webhook.
- El secreto se define al registrar el webhook con `bot:webhook:set`.

## Idempotencia

Telegram reenvía una actualización si no recibe un 200 a tiempo, y el polling puede entregar la misma actualización más de una vez.

- Cada `update_id` se inserta en `bot_actualizaciones`, con índice único por (`canal`, `update_id`).
- Si la inserción viola el índice, la actualización se ignora y no se despacha el job.
- La venta se protege además con un token de confirmación que se consume de forma atómica, bloqueando la fila de la sesión.

## Límite de peticiones

- El webhook usa `throttle:bot-webhook`: 120 peticiones por minuto por IP.
- La vinculación usa `RateLimiter` con la clave `bot:vinculacion:{external_id}`: tras cinco intentos fallidos, el chat queda bloqueado durante 15 minutos. Un vínculo exitoso limpia el contador.

- Las fotos usan `RateLimiter` con la clave `bot:fotos:{canal}:{external_id}`: 15 por minuto por chat.

## Fotos y Gemini

- Solo se analizan fotos de chats vinculados y con permiso.
- A Google se envían la foto y el id, nombre, categoría y descripción de los productos activos. No se envían precios, costos, stock ni datos del usuario.
- La foto no se guarda en el servidor y la petición usa `store: false`, para que no quede en el historial de la API.
- En el plan gratuito de Gemini, Google usa el contenido para mejorar sus productos; en el de pago, no.

## Códigos de vinculación

| Característica | Valor |
|---|---|
| Longitud | 8 caracteres |
| Alfabeto | `ABCDEFGHJKLMNPQRSTUVWXYZ23456789` (sin caracteres ambiguos) |
| Almacenamiento | Hash SHA-256 en `codigo_hash`; el código en claro no se guarda |
| Vigencia | 10 minutos |
| Uso | Único; al vincular se registra `usado_en` |
| Invalidación | Generar un código nuevo elimina los anteriores sin usar del mismo usuario |

El bot normaliza el código recibido (mayúsculas, sin espacios). Si el chat ya está vinculado a otro usuario, el código no se consume y el bot pide desvincular primero. Si el usuario del código no tiene un rol autorizado, el bot responde como si el código fuera inválido, sin revelar el motivo.

## Autorización

| Control | Detalle |
|---|---|
| Roles | Gates `bot.vincular` (`admin`, `vendedor`) y `bot.ver-costos` (`admin`) |
| Asignación de roles | Solo un administrador, desde la sección **Usuarios** del cliente web. No hay registro público |
| Alcance | Cada mensaje y cada callback vuelven a verificar identidad y rol |
| Chat privado | Los grupos y canales se rechazan antes de resolver la identidad |
| Datos sensibles | El costo de los productos solo se muestra al rol `admin` |
| API de vinculación | Cada usuario solo lista y elimina sus propios vínculos |

## Integridad de los precios

- El bot nunca lee un precio del mensaje del usuario.
- El payload de la venta no incluye `precio_unitario`; `CreateVentaAction` lo toma de `productos.precio_venta` dentro de la transacción.
- Al confirmar se vuelve a validar el stock con las filas bloqueadas. Si el stock cambió entre el resumen y la confirmación, la venta se rechaza y el usuario vuelve al carrito.
- Cambiar precios sigue siendo una operación exclusiva del cliente web.

## Manejo de secretos

- El token se lee de `config('services.telegram.token')` y no se expone en respuestas ni en logs.
- Ante un error de conexión, `TelegramClient` registra solo el nombre del método, nunca la URL (que contiene el token).
- Ante un error de la API, registra método, código HTTP y la descripción devuelta por Telegram.

## Sesiones

- Una sesión por (`canal`, `external_id`), con expiración de 15 minutos que se renueva en cada mensaje.
- Una sesión expirada se elimina al consultarla.
- `bot:limpiar` elimina las sesiones expiradas y los códigos vencidos.

## Fuera del alcance

- Salvo la gestión de usuarios, que exige el rol `admin`, la API REST no tiene políticas de autorización por recurso: cualquier usuario autenticado puede operar sobre cualquier registro. El bot no amplía ese acceso (solo pueden usarlo roles autorizados), pero tampoco lo corrige.
- No hay cifrado en reposo de `external_id` ni de `username`; son identificadores de Telegram, no credenciales.
- No hay registro de los mensajes de texto que el usuario envía al bot, solo de las acciones que modifican datos.
