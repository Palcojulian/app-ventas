# 03 — API de vinculación

Estos endpoints permiten que el cliente web vincule la cuenta de un usuario con su chat de Telegram. Están dentro del grupo `auth:sanctum`, bajo el prefijo `/api/v1/bot`.

## Autenticación y permisos

- Requieren un token de Sanctum (`Authorization: Bearer <token>`).
- Solo responden a usuarios con rol `admin` o `vendedor` (gate `bot.vincular`).

| Código | Cuerpo | Cuándo |
|---|---|---|
| 401 | `{"success": false, "message": "No autenticado. Por favor, inicie sesión para continuar.", "error": "Unauthorized"}` | Sin token o token inválido |
| 403 | `{"message": "This action is unauthorized."}` | El usuario no tiene un rol autorizado |

## Generar un código

```
POST /api/v1/bot/vinculos
```

No requiere cuerpo.

```json
{
  "success": true,
  "message": "Código de vinculación generado.",
  "data": {
    "codigo": "K7M2P9QX",
    "expira_en": "2026-12-29T05:10:00+00:00",
    "bot_username": "app_ventas_bot",
    "enlace": "https://t.me/app_ventas_bot?start=K7M2P9QX"
  }
}
```

- Respuesta `201`.
- El código tiene ocho caracteres, se guarda como hash SHA-256 y es de un solo uso.
- Expira a los diez minutos.
- Generar un código nuevo invalida el anterior sin usar del mismo usuario.
- `bot_username` y `enlace` son `null` si `TELEGRAM_BOT_USERNAME` no está configurado.

## Listar los vínculos del usuario

```
GET /api/v1/bot/vinculos
```

```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "id_usuario": 7,
      "canal": "telegram",
      "external_id": "1001",
      "username": "juan",
      "vinculado_en": "2026-12-29T04:55:00.000000Z",
      "ultimo_uso_en": "2026-12-29T05:02:00.000000Z",
      "created_at": "2026-12-29T04:55:00.000000Z",
      "updated_at": "2026-12-29T05:02:00.000000Z"
    }
  ]
}
```

Solo incluye los vínculos del usuario autenticado.

## Eliminar un vínculo

```
DELETE /api/v1/bot/vinculos/{id}
```

| Código | Cuerpo |
|---|---|
| 200 | `{"success": true, "message": "Vínculo eliminado correctamente."}` |
| 404 | `{"success": false, "message": "Vínculo no encontrado."}` |

Devuelve 404 tanto si el vínculo no existe como si pertenece a otro usuario. La eliminación queda registrada en `logs_sistema` con la acción `bot_vinculo_eliminado`.

## Flujo recomendado para el cliente web

1. En la pantalla de perfil, un botón "Vincular Telegram" llama a `POST /api/v1/bot/vinculos`.
2. La pantalla muestra el código y el enlace, con la fecha de expiración.
3. El usuario abre el enlace (Telegram envía `/start CODIGO`) o copia el código y lo envía con `/vincular CODIGO`.
4. La pantalla puede consultar `GET /api/v1/bot/vinculos` para mostrar el estado y ofrecer "Desvincular".

Después de desvincular, el chat deja de tener acceso al bot hasta que se vincule de nuevo.

## Errores del lado del bot

| Situación | Respuesta del bot |
|---|---|
| Código inexistente, expirado o ya usado | "El código no es válido o ya expiró. Genera uno nuevo desde el cliente web." |
| El chat ya está vinculado a otro usuario | "Este chat ya está vinculado a otro usuario. Desvíncula la cuenta desde el cliente web antes de volver a intentarlo." |
| Cinco intentos fallidos | "Demasiados intentos fallidos. Espera unos minutos e inténtalo de nuevo." (bloqueo de 15 minutos) |
| El usuario del código no tiene rol autorizado | Se responde como código inválido, sin revelar el motivo |
