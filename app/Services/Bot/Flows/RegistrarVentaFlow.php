<?php

namespace App\Services\Bot\Flows;

use App\Exceptions\StockInsuficienteException;
use App\Http\Requests\Ventas\StoreVentaRequest;
use App\Models\LogSistema;
use App\Models\Producto;
use App\Models\SesionBot;
use App\Models\User;
use App\Models\Venta;
use App\Queries\Clientes\SearchClientes;
use App\Queries\Productos\SearchProductos;
use App\Services\Bot\BotContext;
use App\Services\Bot\BotFlow;
use App\Services\Bot\ConversationManager;
use App\Services\Bot\TelegramClient;
use App\Services\Ventas\VentaService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class RegistrarVentaFlow extends BotFlow
{
    private const METODOS_PAGO = ['efectivo', 'tarjeta', 'transferencia'];

    private const ESTADOS = ['completado', 'pendiente'];

    private const HORAS_RECORDAR_CONFIRMACION = 24;

    public function __construct(
        TelegramClient $telegram,
        ConversationManager $conversaciones,
        private SearchClientes $searchClientes,
        private SearchProductos $searchProductos,
        private VentaService $ventaService,
    ) {
        parent::__construct($telegram, $conversaciones);
    }

    public function prefijo(): string
    {
        return 'rv';
    }

    public function iniciar(BotContext $contexto): void
    {
        $this->conversaciones->iniciar($contexto->canal, $contexto->externalId, $this->prefijo(), 'cliente', [
            'items' => [],
        ]);

        $this->responder(
            $contexto,
            "🛒 <b>Registrar venta</b>\n\nEscribe el <b>nombre o correo</b> del cliente.\n\nUsa /cancelar para salir."
        );
    }

    public function alRecibirTexto(BotContext $contexto, string $texto): void
    {
        $sesion = $this->sesionActiva($contexto);

        if ($sesion === null) {
            $this->responder($contexto, 'La venta en curso expiró. Usa /menu para comenzar de nuevo.');

            return;
        }

        $datos = $sesion->datos ?? [];

        match ($sesion->paso) {
            'cliente' => $this->buscarCliente($contexto, $texto),
            'producto' => $this->buscarProducto($contexto, $datos, $texto),
            'cantidad' => $this->recibirCantidad($contexto, $sesion, $datos, $texto),
            'pago_texto' => $this->recibirMetodoPago($contexto, $sesion, $datos, $texto),
            default => $this->responder($contexto, 'Usa los botones para continuar o /cancelar para salir.'),
        };
    }

    public function alRecibirCallback(BotContext $contexto, string $accion): void
    {
        $sesion = $this->sesionActiva($contexto);

        if ($sesion === null) {
            if (str_starts_with($accion, 'confirmar:')) {
                $this->responderConfirmacionUsada($contexto, Str::after($accion, 'confirmar:'));

                return;
            }

            $this->iniciar($contexto);

            return;
        }

        $datos = $sesion->datos ?? [];
        [$opcion, $parametro] = array_pad(explode(':', $accion, 2), 2, null);

        match ($opcion) {
            'cliente' => $this->elegirCliente($contexto, $sesion, $datos, $parametro),
            'prod' => $this->elegirProducto($contexto, $sesion, $datos, $parametro),
            'quitar' => $this->quitarItem($contexto, $sesion, $datos, $parametro),
            'fin' => $this->continuarAlPago($contexto, $sesion, $datos),
            'pago' => $this->elegirMetodoPago($contexto, $sesion, $datos, $parametro),
            'estado' => $this->elegirEstado($contexto, $sesion, $datos, $parametro),
            'confirmar' => $this->confirmar($contexto, $sesion, $datos, $parametro),
            'cancelar' => $this->cancelar($contexto),
            default => parent::alRecibirCallback($contexto, $accion),
        };
    }

    private function buscarCliente(BotContext $contexto, string $texto): void
    {
        $termino = trim($texto);

        if (mb_strlen($termino) < 2) {
            $this->responder($contexto, 'Escribe al menos 2 caracteres para buscar al cliente.');

            return;
        }

        $clientes = $this->searchClientes->handle($termino);

        if ($clientes->isEmpty()) {
            $this->responder($contexto, 'No encontré usuarios para «'.e($termino).'». Intenta con otro nombre o correo.');

            return;
        }

        $teclado = $clientes->map(fn (User $cliente): array => [[
            'text' => Str::limit($cliente->name.' · '.$cliente->email, 60),
            'callback_data' => 'rv:cliente:'.$cliente->id,
        ]])->all();

        $teclado[] = [['text' => '🏠 Menú', 'callback_data' => 'menu:volver']];

        $this->responder($contexto, 'Selecciona el cliente:', $teclado);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function elegirCliente(BotContext $contexto, SesionBot $sesion, array $datos, ?string $id): void
    {
        $cliente = $id !== null && ctype_digit($id) ? User::find((int) $id) : null;

        if ($cliente === null) {
            $this->responder($contexto, 'Ese usuario ya no existe. Escribe otro nombre o correo.');

            return;
        }

        $datos['cliente_id'] = $cliente->id;
        $datos['cliente_nombre'] = $cliente->name;
        $this->conversaciones->actualizar($sesion, 'producto', $datos);

        $this->responder(
            $contexto,
            'Cliente: <b>'.e($cliente->name)."</b>\n\n".$this->textoCarrito($datos)
            .'Escribe el <b>nombre o código</b> del producto a agregar.',
            $this->tecladoCarrito($datos)
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function buscarProducto(BotContext $contexto, array $datos, string $texto): void
    {
        $termino = trim($texto);

        if (mb_strlen($termino) < 2) {
            $this->responder($contexto, 'Escribe al menos 2 caracteres para buscar el producto.');

            return;
        }

        $productos = $this->searchProductos->handle($termino);

        if ($productos->isEmpty()) {
            $this->responder(
                $contexto,
                'No encontré productos para «'.e($termino).'». Intenta con otro nombre o código.',
                $this->tecladoCarrito($datos)
            );

            return;
        }

        $teclado = $productos->map(fn (Producto $producto): array => [[
            'text' => Str::limit($producto->codigo.' · '.$producto->nombre, 32)
                .' — '.$this->dinero($producto->precio_venta)
                .' (stock '.$producto->stock_actual.')',
            'callback_data' => 'rv:prod:'.$producto->id,
        ]])->all();

        $this->responder($contexto, 'Selecciona el producto a agregar:', array_merge($teclado, $this->tecladoCarrito($datos)));
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function elegirProducto(BotContext $contexto, SesionBot $sesion, array $datos, ?string $id): void
    {
        if (! $this->tieneCliente($contexto, $sesion, $datos)) {
            return;
        }

        $producto = $id !== null && ctype_digit($id) ? Producto::find((int) $id) : null;

        if ($producto === null || $producto->estado !== 'activo') {
            $this->responder(
                $contexto,
                'Ese producto ya no está disponible. Escribe otro nombre o código.',
                $this->tecladoCarrito($datos)
            );

            return;
        }

        $datos['producto_id'] = $producto->id;
        $this->conversaciones->actualizar($sesion, 'cantidad', $datos);

        $this->responder(
            $contexto,
            'Producto: <b>'.e($producto->nombre)."</b>\n"
            .'Precio: '.$this->dinero($producto->precio_venta)."\n"
            .'Stock disponible: '.$producto->stock_actual."\n\n"
            .'¿Qué cantidad deseas agregar?'
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function recibirCantidad(BotContext $contexto, SesionBot $sesion, array $datos, string $texto): void
    {
        $cantidad = trim($texto);

        if (! preg_match('/^[1-9]\d{0,5}$/', $cantidad)) {
            $this->responder($contexto, 'Escribe la cantidad usando solo números enteros (por ejemplo: 3).');

            return;
        }

        $producto = Producto::find((int) ($datos['producto_id'] ?? 0));

        if ($producto === null) {
            unset($datos['producto_id']);
            $this->conversaciones->actualizar($sesion, 'producto', $datos);
            $this->responder(
                $contexto,
                'Ese producto ya no existe. Escribe otro nombre o código.',
                $this->tecladoCarrito($datos)
            );

            return;
        }

        $datos = $this->agregarItem($datos, $producto, (int) $cantidad);
        $this->conversaciones->actualizar($sesion, 'producto', $datos);

        $advertencia = '';

        if ($producto->stock_actual < $this->cantidadEnCarrito($datos, $producto->id)) {
            $advertencia = "\n\n⚠️ La cantidad supera el stock disponible ({$producto->stock_actual}). "
                .'Solo podrás registrar la venta como <b>pendiente</b>.';
        }

        $this->responder(
            $contexto,
            $this->textoCarrito($datos).$advertencia.'Escribe otro producto o pulsa <b>Continuar</b>.',
            $this->tecladoCarrito($datos)
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function quitarItem(BotContext $contexto, SesionBot $sesion, array $datos, ?string $indice): void
    {
        $items = $datos['items'] ?? [];
        $posicion = $indice !== null && ctype_digit($indice) ? (int) $indice : -1;

        if (! array_key_exists($posicion, $items)) {
            $this->responder($contexto, 'Ese producto ya no está en el carrito.', $this->tecladoCarrito($datos));

            return;
        }

        unset($items[$posicion]);
        $datos['items'] = array_values($items);
        $this->conversaciones->actualizar($sesion, 'producto', $datos);

        $this->responder(
            $contexto,
            $this->textoCarrito($datos).$this->instruccionProducto($datos),
            $this->tecladoCarrito($datos)
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function continuarAlPago(BotContext $contexto, SesionBot $sesion, array $datos): void
    {
        if (! $this->tieneCliente($contexto, $sesion, $datos)) {
            return;
        }

        if (($datos['items'] ?? []) === []) {
            $this->responder($contexto, 'Agrega al menos un producto antes de continuar.');

            return;
        }

        $this->conversaciones->actualizar($sesion, 'pago', $datos);

        $this->responder($contexto, '¿Cuál es el método de pago?', [
            [
                ['text' => '💵 Efectivo', 'callback_data' => 'rv:pago:efectivo'],
                ['text' => '💳 Tarjeta', 'callback_data' => 'rv:pago:tarjeta'],
            ],
            [
                ['text' => '🏦 Transferencia', 'callback_data' => 'rv:pago:transferencia'],
                ['text' => '✏️ Otro', 'callback_data' => 'rv:pago:otro'],
            ],
            [['text' => '🏠 Menú', 'callback_data' => 'menu:volver']],
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function elegirMetodoPago(BotContext $contexto, SesionBot $sesion, array $datos, ?string $metodo): void
    {
        if ($metodo === 'otro') {
            $this->conversaciones->actualizar($sesion, 'pago_texto', $datos);
            $this->responder($contexto, 'Escribe el método de pago (máximo 50 caracteres).');

            return;
        }

        if ($metodo === null || ! in_array($metodo, self::METODOS_PAGO, true)) {
            parent::alRecibirCallback($contexto, 'pago');

            return;
        }

        $datos['metodo_pago'] = $metodo;
        $this->preguntarEstado($contexto, $sesion, $datos);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function recibirMetodoPago(BotContext $contexto, SesionBot $sesion, array $datos, string $texto): void
    {
        $metodo = trim($texto);

        if (mb_strlen($metodo) < 2 || mb_strlen($metodo) > 50) {
            $this->responder($contexto, 'Escribe un método de pago de entre 2 y 50 caracteres.');

            return;
        }

        $datos['metodo_pago'] = $metodo;
        $this->preguntarEstado($contexto, $sesion, $datos);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function preguntarEstado(BotContext $contexto, SesionBot $sesion, array $datos): void
    {
        $this->conversaciones->actualizar($sesion, 'estado', $datos);

        $this->responder($contexto, '¿En qué estado quedará la venta?', [
            [['text' => '✅ Completada (descuenta stock)', 'callback_data' => 'rv:estado:completado']],
            [['text' => '⏳ Pendiente', 'callback_data' => 'rv:estado:pendiente']],
            [['text' => '🏠 Menú', 'callback_data' => 'menu:volver']],
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function elegirEstado(BotContext $contexto, SesionBot $sesion, array $datos, ?string $estado): void
    {
        if ($estado === null || ! in_array($estado, self::ESTADOS, true)) {
            parent::alRecibirCallback($contexto, 'estado');

            return;
        }

        $datos['estado'] = $estado;
        [$datos, $eliminados] = $this->refrescarPrecios($datos);

        if (($datos['items'] ?? []) === []) {
            $this->conversaciones->actualizar($sesion, 'producto', $datos);
            $this->responder(
                $contexto,
                'Los productos del carrito ya no están disponibles. Escribe el nombre o código del producto a agregar.'
            );

            return;
        }

        $datos['token'] = Str::random(16);
        $this->conversaciones->actualizar($sesion, 'confirmacion', $datos);

        $this->responder($contexto, $this->textoResumen($datos, $eliminados), [
            [
                ['text' => '✅ Confirmar', 'callback_data' => 'rv:confirmar:'.$datos['token']],
                ['text' => '❌ Cancelar', 'callback_data' => 'rv:cancelar'],
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function confirmar(BotContext $contexto, SesionBot $sesion, array $datos, ?string $token): void
    {
        if ($token === null || ! $this->conversaciones->consumirConfirmacion($sesion, $token)) {
            $this->responderConfirmacionUsada($contexto, $token);

            return;
        }

        $payload = [
            'id_cliente' => $datos['cliente_id'] ?? null,
            'metodo_pago' => $datos['metodo_pago'] ?? null,
            'estado' => $datos['estado'] ?? null,
            'detalles' => array_map(
                fn (array $item): array => [
                    'id_producto' => $item['id'],
                    'cantidad' => $item['cantidad'],
                ],
                $datos['items'] ?? []
            ),
        ];

        $request = new StoreVentaRequest;
        $validador = Validator::make($payload, $request->rules(), $request->messages());

        if ($validador->fails()) {
            $this->volverAlCarrito($contexto, $datos, 'No pude registrar la venta: '.e($validador->errors()->first()));

            return;
        }

        try {
            $venta = $this->ventaService->create($payload, $contexto->usuario->id);
        } catch (StockInsuficienteException $e) {
            $this->volverAlCarrito(
                $contexto,
                $datos,
                '⚠️ '.e($e->getMessage())."\n\nAjusta el carrito o registra la venta como pendiente."
            );

            return;
        } catch (Throwable $e) {
            Log::error('Error al registrar la venta desde Telegram.', [
                'id_usuario' => $contexto->usuario->id,
                'external_id' => $contexto->externalId,
                'excepcion' => $e::class,
                'mensaje' => $e->getMessage(),
            ]);

            $this->volverAlCarrito($contexto, $datos, 'Ocurrió un error al registrar la venta. Intenta nuevamente.');

            return;
        }

        $this->registrarConfirmacion($contexto, $venta, $token);

        $this->responder(
            $contexto,
            "✅ <b>Venta registrada</b>\n"
            .'Factura: '.e($venta->numero_factura)."\n"
            .'Total: '.$this->dinero($venta->total)."\n"
            .'Estado: '.e($venta->estado)."\n\n"
            .'Usa /menu para volver al menú principal.',
            MenuFlow::teclado()
        );
    }

    /**
     * La venta ya está guardada: un fallo aquí no debe impedir que el usuario reciba la confirmación.
     */
    private function registrarConfirmacion(BotContext $contexto, Venta $venta, string $token): void
    {
        try {
            Cache::put(
                $this->claveConfirmacion($contexto, $token),
                $venta->numero_factura,
                now()->addHours(self::HORAS_RECORDAR_CONFIRMACION)
            );

            LogSistema::create([
                'id_usuario' => $contexto->usuario->id,
                'accion' => 'venta_registrada_bot',
                'descripcion' => 'Venta '.$venta->numero_factura.' registrada desde Telegram (external_id '
                    .$contexto->externalId.'). Total: '.$this->dinero($venta->total).'.',
            ]);
        } catch (Throwable $e) {
            Log::error('La venta se registró desde Telegram, pero falló su registro posterior.', [
                'id_venta' => $venta->id,
                'excepcion' => $e::class,
                'mensaje' => $e->getMessage(),
            ]);
        }
    }

    private function responderConfirmacionUsada(BotContext $contexto, ?string $token): void
    {
        $factura = $token === null ? null : Cache::get($this->claveConfirmacion($contexto, $token));

        $mensaje = is_string($factura)
            ? '✅ Esta venta ya fue registrada con la factura <b>'.e($factura).'</b>. No hace falta confirmarla de nuevo.'
            : 'Esta confirmación ya no es válida. Revisa <b>Ventas</b> antes de volver a registrarla.';

        $this->responder($contexto, $mensaje, [
            [
                ['text' => '🧾 Ventas', 'callback_data' => 'menu:ventas'],
                ['text' => '🏠 Menú', 'callback_data' => 'menu:volver'],
            ],
        ]);
    }

    private function claveConfirmacion(BotContext $contexto, string $token): string
    {
        return 'bot:venta-confirmada:'.$contexto->canal.':'.$contexto->externalId.':'.$token;
    }

    private function cancelar(BotContext $contexto): void
    {
        $this->conversaciones->finalizar($contexto->canal, $contexto->externalId);
        $this->responder($contexto, 'Registro de venta cancelado.', MenuFlow::teclado());
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function volverAlCarrito(BotContext $contexto, array $datos, string $mensaje): void
    {
        unset($datos['token'], $datos['producto_id']);

        $this->conversaciones->iniciar($contexto->canal, $contexto->externalId, $this->prefijo(), 'producto', $datos);

        $this->responder(
            $contexto,
            $mensaje."\n\n".$this->textoCarrito($datos).$this->instruccionProducto($datos),
            $this->tecladoCarrito($datos)
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function tieneCliente(BotContext $contexto, SesionBot $sesion, array $datos): bool
    {
        if (! empty($datos['cliente_id'])) {
            return true;
        }

        $this->conversaciones->actualizar($sesion, 'cliente', $datos);
        $this->responder($contexto, 'Primero selecciona el cliente. Escribe su nombre o correo.');

        return false;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function refrescarPrecios(array $datos): array
    {
        $items = $datos['items'] ?? [];
        $ids = array_map(fn (array $item): int => (int) $item['id'], $items);
        $productos = Producto::query()->whereIn('id', $ids)->get()->keyBy('id');

        $itemsActualizados = [];
        $eliminados = [];

        foreach ($items as $item) {
            $producto = $productos->get((int) $item['id']);

            if ($producto === null || $producto->estado !== 'activo') {
                $eliminados[] = (string) $item['nombre'];

                continue;
            }

            $item['codigo'] = $producto->codigo;
            $item['nombre'] = $producto->nombre;
            $item['precio'] = (float) $producto->precio_venta;
            $itemsActualizados[] = $item;
        }

        $datos['items'] = $itemsActualizados;

        return [$datos, $eliminados];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function agregarItem(array $datos, Producto $producto, int $cantidad): array
    {
        $items = $datos['items'] ?? [];

        foreach ($items as $indice => $item) {
            if ((int) $item['id'] === $producto->id) {
                $items[$indice]['cantidad'] = (int) $item['cantidad'] + $cantidad;
                $datos['items'] = array_values($items);
                unset($datos['producto_id']);

                return $datos;
            }
        }

        $items[] = [
            'id' => $producto->id,
            'codigo' => $producto->codigo,
            'nombre' => $producto->nombre,
            'precio' => (float) $producto->precio_venta,
            'cantidad' => $cantidad,
        ];

        $datos['items'] = array_values($items);
        unset($datos['producto_id']);

        return $datos;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function totalEstimado(array $items): float
    {
        return array_sum(array_map(
            fn (array $item): float => (int) $item['cantidad'] * (float) $item['precio'],
            $items
        ));
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function cantidadEnCarrito(array $datos, int $idProducto): int
    {
        $total = 0;

        foreach ($datos['items'] ?? [] as $item) {
            if ((int) $item['id'] === $idProducto) {
                $total += (int) $item['cantidad'];
            }
        }

        return $total;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function textoCarrito(array $datos): string
    {
        $items = $datos['items'] ?? [];

        if ($items === []) {
            return '';
        }

        $lineas = ['🛒 <b>Carrito</b>'];

        foreach ($items as $item) {
            $lineas[] = '• '.$item['cantidad'].' × '.e((string) $item['nombre'])
                .' — '.$this->dinero((int) $item['cantidad'] * (float) $item['precio']);
        }

        $lineas[] = 'Total estimado: <b>'.$this->dinero($this->totalEstimado($items)).'</b>';

        return implode("\n", $lineas)."\n\n";
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function instruccionProducto(array $datos): string
    {
        return ($datos['items'] ?? []) === []
            ? 'Escribe el <b>nombre o código</b> del producto a agregar.'
            : 'Escribe otro producto o pulsa <b>Continuar</b>.';
    }

    /**
     * @param  array<string, mixed>  $datos
     * @param  list<string>  $eliminados
     */
    private function textoResumen(array $datos, array $eliminados = []): string
    {
        $lineas = ['🧾 <b>Resumen de la venta</b>'];

        if ($eliminados !== []) {
            $lineas[] = '⚠️ Se quitaron del carrito: '.e(implode(', ', $eliminados));
        }

        $lineas[] = 'Cliente: '.e((string) ($datos['cliente_nombre'] ?? '—'));
        $lineas[] = 'Método de pago: '.e((string) ($datos['metodo_pago'] ?? '—'));
        $lineas[] = 'Estado: '.e((string) ($datos['estado'] ?? '—'));
        $lineas[] = '';

        foreach ($datos['items'] ?? [] as $item) {
            $lineas[] = '• '.$item['cantidad'].' × '.e((string) $item['nombre'])
                .' ('.$this->dinero((float) $item['precio']).') = '
                .$this->dinero((int) $item['cantidad'] * (float) $item['precio']);
        }

        $lineas[] = '';
        $lineas[] = 'Total: <b>'.$this->dinero($this->totalEstimado($datos['items'] ?? [])).'</b>';
        $lineas[] = '';
        $lineas[] = '¿Confirmas el registro de la venta?';

        return implode("\n", $lineas);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<int, array<int, array{text: string, callback_data: string}>>
     */
    private function tecladoCarrito(array $datos): array
    {
        $items = $datos['items'] ?? [];
        $teclado = [];

        foreach ($items as $indice => $item) {
            $teclado[] = [[
                'text' => '❌ '.Str::limit((string) $item['nombre'], 30).' (×'.$item['cantidad'].')',
                'callback_data' => 'rv:quitar:'.$indice,
            ]];
        }

        if ($items !== []) {
            $teclado[] = [['text' => '✅ Continuar', 'callback_data' => 'rv:fin']];
        }

        $teclado[] = [['text' => '🏠 Menú', 'callback_data' => 'menu:volver']];

        return $teclado;
    }
}
