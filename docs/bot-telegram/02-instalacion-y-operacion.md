# 02 — Instalación y operación

## Requisitos

- PHP 8.4 con `pdo_mysql` (es lo que usa la imagen del proyecto).
- MySQL 8.
- Un worker de cola: `QUEUE_CONNECTION=database` en `.env`.
- Un bot de Telegram creado en [BotFather](https://t.me/BotFather).

## Variables de entorno

| Variable | Obligatoria | Descripción |
|---|---|---|
| `TELEGRAM_BOT_TOKEN` | Sí | Token entregado por BotFather. |
| `TELEGRAM_WEBHOOK_SECRET` | Solo con webhook | Secreto de 1 a 256 caracteres (`A-Z`, `a-z`, `0-9`, `_`, `-`) que Telegram envía en `X-Telegram-Bot-Api-Secret-Token`. |
| `TELEGRAM_BOT_USERNAME` | No | Nombre del bot sin `@`. Si está, la API de vinculación devuelve el enlace `https://t.me/<bot>?start=<codigo>`. |
| `TELEGRAM_API_URL` | No | Base de la API. Por defecto `https://api.telegram.org`. |
| `GEMINI_API_KEY` | Solo para fotos | Clave de [Google AI Studio](https://aistudio.google.com/). Sin ella, el bot avisa de que el reconocimiento por foto no está configurado; lo demás funciona igual. |
| `GEMINI_MODEL` | No | Modelo que analiza las fotos. Por defecto `gemini-3.5-flash-lite`. |

Las variables se leen desde `config/services.php`. Si usas `config:cache`, reconstruye la caché después de cambiarlas. Reinicia también la cola, que las lee al arrancar.

## Puesta en marcha

1. Crear el bot en BotFather con `/newbot` y copiar el token.
2. Definir las variables en `.env`.
3. Aplicar migraciones y levantar la cola:

   ```bash
   docker compose up -d --build
   ```

   El entrypoint del contenedor `app` ejecuta `php artisan migrate --force`; el servicio `queue` arranca `php artisan queue:work --tries=3 --timeout=60`.

4. Verificar que el worker está activo: `docker compose ps` debe mostrar `app`, `queue` y `mysql`.

## Modo desarrollo: polling

No requiere URL pública.

```bash
php artisan bot:polling            # bucle continuo con espera de 25 s
php artisan bot:polling --once     # procesa lo pendiente y sale
php artisan bot:polling --timeout=10
```

El polling y el webhook son excluyentes: mientras haya un webhook registrado, Telegram no entrega actualizaciones por `getUpdates`. Si habías registrado un webhook, elimínalo antes:

```bash
php artisan bot:webhook:delete
```

Al arrancar en modo continuo publica los comandos en el botón de menú de Telegram.

## Modo producción: webhook

Requiere un dominio con HTTPS.

```bash
php artisan bot:webhook:set https://tu-dominio/api/webhooks/telegram
php artisan bot:webhook:set https://tu-dominio/api/webhooks/telegram --drop-pending
```

- Si no se indica URL, se usa `route('webhooks.telegram')`, que depende de `APP_URL`.
- El comando falla si la URL no empieza por `https://` o si falta `TELEGRAM_WEBHOOK_SECRET`.
- Telegram reenvía la actualización si no recibe un 200 a tiempo. El webhook responde de inmediato y procesa en cola.

## Vinculación de usuarios

1. El usuario entra en **Ver perfil** del cliente web, pulsa **Vincular Telegram** (`POST /api/v1/bot/vinculos`) y recibe un código de ocho caracteres, válido por diez minutos.
2. Abre el enlace devuelto o envía `/vincular CODIGO` al bot.
3. El bot valida el código, crea el vínculo y muestra el menú.

Solo pueden vincularse usuarios con rol `admin` o `vendedor`. Los usuarios y sus roles los gestiona un administrador en la sección **Usuarios** del cliente web. El primer administrador se crea con `php artisan usuarios:crear-admin {email}`. Ver [Usuarios y roles](../README.md#usuarios-y-roles). El contrato completo está en [03 — API de vinculación](03-api-de-vinculacion.md).

## Limpieza de datos

```bash
php artisan bot:limpiar
php artisan bot:limpiar --dias=30
```

Elimina las actualizaciones con más de siete días (o los indicados), las sesiones expiradas y los códigos vencidos hace más de un día. Está programado a diario en `routes/console.php`; para que se ejecute hace falta el scheduler (`php artisan schedule:work` o un cron a `schedule:run`), que el contenedor no arranca por sí solo.

## Comandos

| Comando | Descripción |
|---|---|
| `bot:polling` | Obtiene actualizaciones por espera larga y despacha los jobs. |
| `bot:webhook:set {url?} {--drop-pending}` | Registra el webhook en Telegram y publica los comandos del bot. |
| `bot:webhook:delete` | Elimina el webhook y habilita el polling. |
| `bot:limpiar {--dias=7}` | Limpia actualizaciones, sesiones y códigos viejos. |
| `usuarios:crear-admin {email}` | Crea el primer administrador o da el rol `admin` a un usuario existente. |

## Problemas frecuentes

| Síntoma | Causa probable | Solución |
|---|---|---|
| El webhook responde 403 | `TELEGRAM_WEBHOOK_SECRET` vacío o distinto al registrado | Definir el secreto y ejecutar `bot:webhook:set` de nuevo |
| El webhook responde 400 | El cuerpo no incluye `update_id` | Revisar que Telegram esté enviando la actualización al endpoint correcto |
| El bot no responde, pero el webhook devuelve 200 | No hay worker de cola activo | Levantar el servicio `queue` o `php artisan queue:work` |
| `RuntimeException: El token del bot de Telegram no está configurado` | `TELEGRAM_BOT_TOKEN` vacío | Definir la variable y reconstruir la caché de configuración |
| `bot:polling` no recibe nada | Hay un webhook activo | Ejecutar `bot:webhook:delete` |
| El mensaje "Tu usuario no tiene permisos para usar este bot" | El usuario no tiene rol `admin` ni `vendedor` | Un administrador debe asignarle el rol en la sección **Usuarios** del cliente web |
| `GET /` devuelve 500 con "No application encryption key has been specified" | `APP_KEY` vacío en `.env` | Ejecutar `php artisan key:generate` |
