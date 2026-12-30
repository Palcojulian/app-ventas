# Documentación

- [Bot de Telegram](bot-telegram/README.md): consultas y registro de ventas desde Telegram para el personal interno.
- [Usuarios y roles](#usuarios-y-roles)
- [Categorías y códigos de producto](#categorías-y-códigos-de-producto)

## Usuarios y roles

No hay registro público: un administrador crea las cuentas y asigna los roles desde la sección **Usuarios** del cliente web.

| Rol | Qué permite |
|---|---|
| `admin` | Gestionar usuarios y usar el bot, incluido el costo de los productos |
| `vendedor` | Usar el bot |
| `cliente` | Nada adicional |

La migración `2026_12_30_120000_add_cliente_por_defecto` crea `systemcliente` (`system@correo.com`, rol `cliente`), al que se asignan las ventas del bot y del cliente web. Su contraseña es aleatoria. No cambies su correo: el sistema lo busca por él y, si no lo encuentra, crea otro.

Los roles solo limitan la gestión de usuarios y el bot. El resto de la API (ventas, compras, productos, categorías y proveedores) sigue abierto a cualquier usuario autenticado.

### Primer administrador

```bash
php artisan usuarios:crear-admin correo@ejemplo.com
```

Pide el nombre y la contraseña. Si el correo ya existe, le añade el rol `admin` y conserva su contraseña y sus demás roles.

### API

Requiere un token de Sanctum y el rol `admin` (gate `usuarios.gestionar`); sin él responde 403.

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/api/v1/usuarios` | Lista los usuarios con sus roles |
| `POST` | `/api/v1/usuarios` | Crea un usuario |
| `PUT` | `/api/v1/usuarios/{id}` | Cambia los datos, los roles y, si se envía, la contraseña |

```json
{
  "name": "Ana Pérez",
  "email": "ana@ejemplo.com",
  "password": "una-clave-segura",
  "roles": ["vendedor"]
}
```

- `password`: de 8 a 72 caracteres. Es obligatoria al crear y opcional al editar.
- `roles`: al menos uno. La lista enviada reemplaza a la anterior.
- Cambiar la contraseña cierra las sesiones del usuario. Si un administrador cambia la suya, conserva la sesión que está usando.
- Un administrador no puede quitarse su propio rol `admin`.
- Las altas y los cambios se registran en `logs_sistema` (`usuario_creado`, `usuario_actualizado`).
- No hay ruta para eliminar usuarios, porque se borrarían también sus ventas.

`POST /api/auth/login` y `GET /api/auth/me` devuelven el usuario con sus `roles`.

## Categorías y códigos de producto

Cada producto pertenece a una sola categoría. La migración `2026_12_29_230000_add_categorias_base` crea estas, salvo que ya exista una con el mismo nombre o prefijo:

| Categoría | Prefijo |
|---|---|
| Granos y despensa | `DES` |
| Bebidas | `BEB` |
| Lácteos | `LAC` |
| Snacks y dulces | `SNK` |
| Aseo | `ASE` |

El usuario puede crear otras desde el cliente web.

- **Prefijo:** es único y se guarda en mayúsculas. Un prefijo repetido responde 422. Las categorías antiguas con prefijos repetidos se pueden seguir editando.
- **Código de producto:** `PREFIJO-0001`. Continúa desde el número más alto que exista con ese prefijo, también al importar desde Excel.
- **Eliminar:** `DELETE /api/v1/categorias/{id}` responde 409 si la categoría tiene productos. En ese caso se puede desactivar.
- **Categorías inactivas:** el cliente web no las ofrece al crear productos. La API y la importación sí las aceptan.
