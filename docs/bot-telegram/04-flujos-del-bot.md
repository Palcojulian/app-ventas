# 04 — Flujos del bot

El bot solo atiende chats privados. Los mensajes de grupos o canales reciben "Este bot solo funciona en un chat privado." y los audios, stickers, archivos y demás contenido reciben un aviso de que solo entiende texto y fotos de productos. Un chat no vinculado recibe las instrucciones de vinculación y nunca datos del sistema.

## Comandos

| Comando | Efecto |
|---|---|
| `/start` | Sin código: muestra el menú si el chat está vinculado, o las instrucciones si no lo está. |
| `/start CODIGO` | Código recibido por enlace profundo: intenta vincular el chat. |
| `/vincular CODIGO` | Valida el código y vincula el chat. |
| `/menu` | Cierra la operación en curso y muestra el menú principal. |
| `/stock` | Inicia la búsqueda de productos. |
| `/venta` | Inicia el registro de una venta. |
| `/ventas` | Muestra las ventas recientes. |
| `/cancelar` | Cierra la operación en curso y responde "Operación cancelada." |
| `/ayuda` | Lista los comandos disponibles. |

Se acepta el sufijo `/comando@nombre_del_bot`. Un comando desconocido devuelve un aviso y el menú.

`/start` solo hace falta la primera vez, porque Telegram lo exige al abrir un bot nuevo.

Los comandos, salvo `/start` y `/vincular`, aparecen en el botón de menú de Telegram, junto al campo de texto. La lista está en `TelegramClient::COMANDOS` y se publica con `setMyCommands` al arrancar `bot:polling` o al ejecutar `bot:webhook:set`.

## Texto libre

Si no hay una búsqueda ni una venta en curso, el bot interpreta el texto como el nombre o código de un producto:

| Texto | Respuesta |
|---|---|
| Coincide con un producto | Su detalle, con precio y stock |
| Coincide con varios | La lista para elegir, hasta 10 |
| No coincide con ninguno | Lo indica y muestra el menú |
| Un saludo ("hola", "buenos días"), un número o un solo carácter | El menú |

Con una búsqueda o una venta en curso, el texto es la respuesta a ese paso.

## Fotos de productos

El bot identifica el producto de una foto con Gemini, comparándola con los nombres, categorías y descripciones de los productos activos. El precio y el stock salen siempre de la base de datos.

| Situación | Qué hace |
|---|---|
| Sin operación en curso, o viendo las ventas | Comienza una venta y propone los productos reconocidos |
| Venta en los pasos `producto` o `cantidad` | Propone los productos y conserva el carrito |
| Venta en los pasos `pago` o `confirmacion` | No analiza la foto; pide usar los botones |
| Consulta de stock | Muestra el detalle, o una lista si hay varias opciones |

- Propone hasta cinco productos con botones `rv:prod:{id}`. Nunca agrega uno sin que el usuario lo pulse.
- Si no reconoce ninguno, o si falla la descarga o Gemini, lo avisa y permite escribir el nombre.
- No cuenta las unidades de la foto: la cantidad se escribe.
- La foto tiene que enviarse como imagen, no como archivo. El texto que la acompañe se ignora.
- Cuanto más completo sea el nombre del producto (marca y presentación), mejor lo reconoce.

## Menú principal

| Botón | Callback | Acción |
|---|---|---|
| 📦 Consultar cantidad disponible | `menu:stock` | Inicia la búsqueda de productos |
| 🧾 Ventas | `menu:ventas` | Muestra la primera página de ventas |
| 🛒 Registrar venta | `menu:venta` | Inicia el registro de venta |
| ❓ Ayuda | `menu:ayuda` | Muestra los comandos |

Cualquier otro callback `menu:` (por ejemplo `menu:volver`) cierra la sesión y vuelve al menú.

## Consulta de stock

1. `menu:stock` abre el paso de búsqueda: "Escribe el nombre o código del producto."
2. El usuario escribe al menos dos caracteres. La búsqueda devuelve hasta diez productos activos, ordenados por nombre.
3. Cada resultado es un botón `stock:p:{id}` con el texto `{codigo} · {nombre} — ${precio} (disponible: {n})`. Los precios se muestran en pesos colombianos: `$1.500,00`.
4. Al pulsar un resultado, el bot muestra el detalle: nombre, código, categoría, precio de venta, cantidad disponible con unidad de medida y cantidad mínima. El costo solo aparece para el rol `admin`.
5. El detalle ofrece "🔍 Buscar otro" (`stock:nueva`) y "🏠 Menú" (`menu:volver`).

Si no hay productos activos registrados, el bot lo avisa al pulsar el botón y no inicia la búsqueda. El registro de venta hace lo mismo.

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

El bot no pregunta el cliente ni el estado:

- **Cliente:** todas las ventas se asignan al cliente por defecto, `systemcliente` (`system@correo.com`).
- **Estado:** siempre `completado`, así que la venta descuenta stock al confirmarla.
- **Método de pago:** por ahora solo efectivo. Para habilitar otro, añádelo a `RegistrarVentaFlow::METODOS_PAGO` con el texto de su botón.

### Pasos

| Paso | Qué espera el bot | Validación | Siguiente |
|---|---|---|---|
| `producto` | Texto: nombre o código | Mínimo 2 caracteres | Lista de hasta 10 productos activos con botones `rv:prod:{id}` |
| `cantidad` | Texto: número entero | Entero mayor que cero, sin superar el stock disponible | Vuelve a `producto` con el carrito actualizado |
| `pago` | Botón: efectivo | — | `confirmacion` |
| `confirmacion` | Botón: confirmar o cancelar | Token de un solo uso | Fin del flujo |

### Carrito

- Si el producto ya está en el carrito, la cantidad se suma a la existente.
- La cantidad acumulada no puede superar el stock: el bot indica cuántas unidades quedan y pide una cantidad menor. Si no queda ninguna, pide otro producto.
- El teclado del carrito muestra un botón `rv:quitar:{indice}` por producto, "✅ Continuar" (`rv:fin`) si hay productos, y "🏠 Menú".
- El total del carrito es estimado; el precio definitivo se toma al confirmar.

### Resumen y confirmación

Al elegir el método de pago, el bot vuelve a leer los productos del carrito:

- Actualiza nombre, código y precio con los valores vigentes.
- Quita los productos que ya no existen o dejaron de estar activos, y lo indica en el resumen.
- Genera un token de 16 caracteres y muestra el resumen con método de pago, líneas, total y los botones "✅ Confirmar" (`rv:confirmar:{token}`) y "❌ Cancelar" (`rv:cancelar`).

Al confirmar:

1. `ConversationManager::consumirConfirmacion` bloquea la fila de la sesión, compara el token con `hash_equals` y la elimina. Si el token no coincide o la sesión ya no está en `confirmacion`, no crea nada: si ese token ya produjo una venta (se recuerda 24 horas), responde "Esta venta ya fue registrada" con su factura; si no, avisa de que la confirmación ya no es válida y pide revisar **Ventas**.
2. Se arma el payload con `metodo_pago`, `estado` y `detalles` (`id_producto` y `cantidad`). No se envían `id_cliente` ni `precio_unitario`.
3. Se valida con las reglas y mensajes de `StoreVentaRequest`.
4. Se llama a `VentaService::create($payload, $usuario->id)`, que asigna el cliente por defecto, aplica el precio de catálogo y descuenta stock.
5. Si falta stock, el bot muestra el mensaje de `StockInsuficienteException` y devuelve el flujo al carrito. Ante cualquier otro error, registra el fallo en el log y también vuelve al carrito.
6. Si todo sale bien, registra la acción `venta_registrada_bot` en `logs_sistema` y responde con factura, total y estado.

Los impuestos y el descuento quedan en cero: se ajustan desde el cliente web.

### Datos de la sesión

```json
{
  "items": [
    { "id": 5, "codigo": "BEB-0001", "nombre": "Gaseosa 1.5L", "precio": 30, "cantidad": 2 }
  ],
  "producto_id": 5,
  "metodo_pago": "efectivo",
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
| `rv:prod:{id}` | Elegir producto |
| `rv:quitar:{indice}`, `rv:fin` | Quitar producto del carrito, continuar al pago |
| `rv:pago:{metodo}` | Método de pago |
| `rv:confirmar:{token}`, `rv:cancelar` | Confirmar o cancelar el registro |

## Límites de Telegram que se respetan

| Límite | Cómo se maneja |
|---|---|
| `callback_data` de 64 bytes | Los callbacks llevan solo ids, índices y un token de 16 caracteres; el estado vive en la sesión |
| Mensajes de 4096 caracteres | `BotFlow::ajustarLongitud` recorta en el último salto de línea antes de 3950 caracteres y añade "…" |
| HTML en `parse_mode` | Todo el texto que proviene de la base de datos se escapa con `e()` |
| Indicador de carga en botones | `answerCallbackQuery` se llama al inicio de cada callback |
