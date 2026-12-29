# 04 — Flujos del bot

El bot solo atiende chats privados. Los mensajes de grupos o canales reciben "Este bot solo funciona en un chat privado." y los mensajes sin texto se ignoran. Un chat no vinculado recibe las instrucciones de vinculación y nunca datos del sistema.

## Comandos

| Comando | Efecto |
|---|---|
| `/start` | Sin código: muestra el menú si el chat está vinculado, o las instrucciones si no lo está. |
| `/start CODIGO` | Código recibido por enlace profundo: intenta vincular el chat. |
| `/vincular CODIGO` | Valida el código y vincula el chat. |
| `/menu` | Cierra la operación en curso y muestra el menú principal. |
| `/cancelar` | Cierra la operación en curso y responde "Operación cancelada." |
| `/ayuda` | Lista los comandos disponibles. |

Se acepta el sufijo `/comando@nombre_del_bot`. Un comando desconocido devuelve un aviso y el menú.

## Menú principal

| Botón | Callback | Acción |
|---|---|---|
| 📦 Consultar stock | `menu:stock` | Inicia la búsqueda de productos |
| 🧾 Ventas | `menu:ventas` | Muestra la primera página de ventas |
| 🛒 Registrar venta | `menu:venta` | Inicia el registro de venta |
| ❓ Ayuda | `menu:ayuda` | Muestra los comandos |

Cualquier otro callback `menu:` (por ejemplo `menu:volver`) cierra la sesión y vuelve al menú.

## Consulta de stock

1. `menu:stock` abre el paso de búsqueda: "Escribe el nombre o código del producto."
2. El usuario escribe al menos dos caracteres. La búsqueda devuelve hasta diez productos activos, ordenados por nombre.
3. Cada resultado es un botón `stock:p:{id}` con el texto `{codigo} · {nombre} — ${precio} (stock {n})`.
4. Al pulsar un resultado, el bot muestra el detalle: nombre, código, categoría, precio de venta, stock con unidad de medida y stock mínimo. El costo solo aparece para el rol `admin`.
5. El detalle ofrece "🔍 Buscar otro" (`stock:nueva`) y "🏠 Menú" (`menu:volver`).

Si no hay resultados, el bot lo indica y permite buscar de nuevo. Si la sesión expiró, pide volver al menú.

## Ventas recientes

1. `menu:ventas` muestra la primera página, con cinco ventas por página, ordenadas de la más reciente a la más antigua.
2. Cada venta es un botón `ventas:v:{id}` con `{factura} · {cliente} · ${total} · {estado}`.
3. Debajo aparecen la navegación (`ventas:pag:{n}`), los filtros `ventas:f:todas`, `ventas:f:pendiente`, `ventas:f:completado` y `ventas:f:cancelado`, y el botón de menú.
4. Al pulsar una venta, el bot muestra la cabecera (factura, cliente, estado, método de pago y fecha) y las líneas `• {cantidad} × {producto} (${precio}) = ${total}`, con el total al final.
5. "⬅️ Volver al listado" (`ventas:list`) regresa a la página y al filtro guardados en la sesión.

La paginación y los filtros editan el mismo mensaje en lugar de enviar uno nuevo. Si se pide una página que ya no tiene ventas, el bot retrocede una página. La fecha se muestra en la zona horaria de la aplicación (UTC por defecto).

## Registro de venta

El estado se guarda en `bot_sesiones` y se renueva en cada mensaje. La sesión expira a los 15 minutos.

### Pasos

| Paso | Qué espera el bot | Validación | Siguiente |
|---|---|---|---|
| `cliente` | Texto: nombre o correo | Mínimo 2 caracteres | Lista de hasta 10 usuarios con botones `rv:cliente:{id}` |
| `producto` | Texto: nombre o código | Mínimo 2 caracteres | Lista de hasta 10 productos activos con botones `rv:prod:{id}` |
| `cantidad` | Texto: número entero | Entero entre 1 y 999999 | Vuelve a `producto` con el carrito actualizado |
| `pago` | Botón: efectivo, tarjeta, transferencia u "otro" | — | `estado`, o `pago_texto` si elige "otro" |
| `pago_texto` | Texto libre | Entre 2 y 50 caracteres | `estado` |
| `estado` | Botón: completada o pendiente | — | `confirmacion` |
| `confirmacion` | Botón: confirmar o cancelar | Token de un solo uso | Fin del flujo |

### Carrito

- Si el producto ya está en el carrito, la cantidad se suma a la existente.
- Si la cantidad acumulada supera el stock, el bot advierte: "Solo podrás registrar la venta como pendiente."
- El teclado del carrito muestra un botón `rv:quitar:{indice}` por producto, "✅ Continuar" (`rv:fin`) si hay productos, y "🏠 Menú".
- El total del carrito es estimado; el precio definitivo se toma al confirmar.

### Resumen y confirmación

Al elegir el estado, el bot vuelve a leer los productos del carrito:

- Actualiza nombre, código y precio con los valores vigentes.
- Quita los productos que ya no existen o dejaron de estar activos, y lo indica en el resumen.
- Genera un token de 16 caracteres y muestra el resumen con cliente, método de pago, estado, líneas, total y los botones "✅ Confirmar" (`rv:confirmar:{token}`) y "❌ Cancelar" (`rv:cancelar`).

Al confirmar:

1. `ConversationManager::consumirConfirmacion` bloquea la fila de la sesión, compara el token con `hash_equals` y la elimina. Si el token no coincide o la sesión ya no está en `confirmacion`, no crea nada: si ese token ya produjo una venta (se recuerda 24 horas), responde "Esta venta ya fue registrada" con su factura; si no, avisa de que la confirmación ya no es válida y pide revisar **Ventas**.
2. Se arma el payload con `id_cliente`, `metodo_pago`, `estado` y `detalles` (`id_producto` y `cantidad`). No se envía `precio_unitario`.
3. Se valida con las reglas y mensajes de `StoreVentaRequest`.
4. Se llama a `VentaService::create($payload, $usuario->id)`, que aplica el precio de catálogo y descuenta stock si el estado es `completado`.
5. Si falta stock, el bot muestra el mensaje de `StockInsuficienteException` y devuelve el flujo al carrito. Ante cualquier otro error, registra el fallo en el log y también vuelve al carrito.
6. Si todo sale bien, registra la acción `venta_registrada_bot` en `logs_sistema` y responde con factura, total y estado.

Los impuestos y el descuento quedan en cero: se ajustan desde el cliente web.

### Datos de la sesión

```json
{
  "cliente_id": 12,
  "cliente_nombre": "Juan Pérez",
  "items": [
    { "id": 5, "codigo": "BEB-0001", "nombre": "Gaseosa 1.5L", "precio": 30, "cantidad": 2 }
  ],
  "producto_id": 5,
  "metodo_pago": "efectivo",
  "estado": "completado",
  "token": "aB3dEfGhIjKlMnOp"
}
```

`producto_id` solo está presente mientras se espera la cantidad. `token` solo existe en el paso `confirmacion`.

## Referencia de callbacks

| Callback | Efecto |
|---|---|
| `menu:stock`, `menu:ventas`, `menu:venta`, `menu:ayuda` | Acciones del menú |
| `menu:volver` | Cierra la sesión y muestra el menú |
| `stock:p:{id}`, `stock:nueva` | Detalle de producto, nueva búsqueda |
| `ventas:v:{id}`, `ventas:pag:{n}`, `ventas:f:{estado}`, `ventas:list` | Detalle, paginación, filtro, volver al listado |
| `rv:cliente:{id}`, `rv:prod:{id}` | Elegir cliente, elegir producto |
| `rv:quitar:{indice}`, `rv:fin` | Quitar producto del carrito, continuar al pago |
| `rv:pago:{metodo}`, `rv:estado:{estado}` | Método de pago, estado de la venta |
| `rv:confirmar:{token}`, `rv:cancelar` | Confirmar o cancelar el registro |

## Límites de Telegram que se respetan

| Límite | Cómo se maneja |
|---|---|
| `callback_data` de 64 bytes | Los callbacks llevan solo ids, índices y un token de 16 caracteres; el estado vive en la sesión |
| Mensajes de 4096 caracteres | `BotFlow::ajustarLongitud` recorta en el último salto de línea antes de 3950 caracteres y añade "…" |
| HTML en `parse_mode` | Todo el texto que proviene de la base de datos se escapa con `e()` |
| Indicador de carga en botones | `answerCallbackQuery` se llama al inicio de cada callback |
