<?php

namespace App\Services\Bot\Flows;

use App\Exceptions\Bot\FotoProductoException;
use App\Models\Producto;
use App\Queries\Productos\ExistenProductosActivos;
use App\Queries\Productos\GetProductoById;
use App\Queries\Productos\SearchProductos;
use App\Services\Bot\BotContext;
use App\Services\Bot\BotFlow;
use App\Services\Bot\ConversationManager;
use App\Services\Bot\FotoProductoService;
use App\Services\Bot\TelegramClient;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ConsultarStockFlow extends BotFlow
{
    public function __construct(
        TelegramClient $telegram,
        ConversationManager $conversaciones,
        private SearchProductos $searchProductos,
        private GetProductoById $getProductoById,
        private ExistenProductosActivos $existenProductosActivos,
        private FotoProductoService $fotos,
    ) {
        parent::__construct($telegram, $conversaciones);
    }

    public function prefijo(): string
    {
        return 'stock';
    }

    public function iniciar(BotContext $contexto): void
    {
        if (! $this->existenProductosActivos->handle()) {
            $this->conversaciones->finalizar($contexto->canal, $contexto->externalId);
            $this->responder($contexto, self::MENSAJE_SIN_PRODUCTOS, [[self::botonMenu()]]);

            return;
        }

        $this->conversaciones->iniciar($contexto->canal, $contexto->externalId, $this->prefijo(), 'buscar');

        $this->responder(
            $contexto,
            "📦 <b>Consultar cantidad disponible</b>\n\nEscribe el <b>nombre o código</b> del producto, o envía una foto.\n\nUsa /cancelar para salir."
        );
    }

    public function alRecibirTexto(BotContext $contexto, string $texto): void
    {
        if ($this->sesionActiva($contexto) === null) {
            $this->responder($contexto, 'La búsqueda expiró. Usa /menu para comenzar de nuevo.');

            return;
        }

        $termino = trim($texto);

        if (mb_strlen($termino) < 2) {
            $this->responder($contexto, 'Escribe al menos 2 caracteres para buscar.');

            return;
        }

        $productos = $this->searchProductos->handle($termino);

        if ($productos->isEmpty()) {
            $this->responder(
                $contexto,
                $this->mensajeSinResultados($termino),
                [[self::botonMenu()]]
            );

            return;
        }

        $this->mostrarResultados($contexto, $termino, $productos);
    }

    public function alRecibirFoto(BotContext $contexto, string $fileId): void
    {
        try {
            $productos = $this->fotos->buscar($contexto, $fileId);
        } catch (FotoProductoException $e) {
            $this->responder($contexto, '⚠️ '.e($e->getMessage()).' Escribe el nombre o código.', [[self::botonMenu()]]);

            return;
        }

        if ($productos->isEmpty()) {
            $this->responder(
                $contexto,
                'No reconocí ningún producto en la foto. Prueba con otra más cercana o escribe el nombre o código.',
                [[self::botonMenu()]]
            );

            return;
        }

        if ($productos->count() === 1) {
            $this->mostrarDetalle($contexto, $productos->first());

            return;
        }

        $this->mostrarResultados($contexto, 'la foto', $productos);
    }

    /**
     * @param  Collection<int, Producto>  $productos
     */
    private function mostrarResultados(BotContext $contexto, string $termino, Collection $productos): void
    {
        $teclado = $productos->map(fn (Producto $producto): array => [[
            'text' => Str::limit($producto->codigo.' · '.$producto->nombre, 32)
                .' — '.$this->dinero($producto->precio_venta)
                .' (disponible: '.$producto->stock_actual.')',
            'callback_data' => 'stock:p:'.$producto->id,
        ]])->all();

        $teclado[] = [self::botonMenu()];

        $this->responder($contexto, 'Resultados para <b>'.e($termino).'</b> (máximo 10):', $teclado);
    }

    /**
     * Busca un producto sin iniciar una sesión. Devuelve false, sin responder, si no hay coincidencias.
     */
    public function buscarDirecto(BotContext $contexto, string $termino): bool
    {
        $productos = $this->searchProductos->handle($termino);

        if ($productos->isEmpty()) {
            return false;
        }

        if ($productos->count() === 1) {
            $this->mostrarDetalle($contexto, $productos->first());
        } else {
            $this->mostrarResultados($contexto, $termino, $productos);
        }

        return true;
    }

    public function mensajeSinResultados(string $termino): string
    {
        return $this->existenProductosActivos->handle()
            ? 'No encontré productos para «'.e(Str::limit($termino, 60)).'». Intenta con otro nombre o código.'
            : self::MENSAJE_SIN_PRODUCTOS;
    }

    public function alRecibirCallback(BotContext $contexto, string $accion): void
    {
        [$opcion, $parametro] = array_pad(explode(':', $accion, 2), 2, null);

        if ($opcion === 'nueva') {
            $this->iniciar($contexto);

            return;
        }

        if ($opcion !== 'p' || $parametro === null || ! ctype_digit($parametro)) {
            parent::alRecibirCallback($contexto, $accion);

            return;
        }

        try {
            $producto = $this->getProductoById->handle((int) $parametro);
        } catch (ModelNotFoundException) {
            $this->responder($contexto, 'Ese producto ya no existe.', [[self::botonMenu()]]);

            return;
        }

        $this->mostrarDetalle($contexto, $producto);
    }

    private function mostrarDetalle(BotContext $contexto, Producto $producto): void
    {
        $this->responder($contexto, $this->detalle($producto, $contexto), [
            [
                ['text' => '🔍 Buscar otro', 'callback_data' => 'stock:nueva'],
                self::botonMenu(),
            ],
        ]);
    }

    private function detalle(Producto $producto, BotContext $contexto): string
    {
        $lineas = [
            '<b>'.e($producto->nombre).'</b>',
            'Código: '.e((string) $producto->codigo),
            'Categoría: '.e((string) $producto->categoria),
            'Precio de venta: '.$this->dinero($producto->precio_venta),
            'Cantidad disponible: '.$producto->stock_actual.($producto->unidad_medida === null ? '' : ' '.e($producto->unidad_medida)),
            'Cantidad mínima: '.$producto->stock_minimo,
        ];

        if (Gate::forUser($contexto->usuario)->allows('bot.ver-costos')) {
            $lineas[] = 'Costo: '.$this->dinero($producto->costo);
        }

        return implode("\n", $lineas);
    }

    /**
     * @return array{text: string, callback_data: string}
     */
    private static function botonMenu(): array
    {
        return ['text' => '🏠 Menú', 'callback_data' => 'menu:volver'];
    }
}
