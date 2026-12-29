<?php

namespace App\Services\Bot\Flows;

use App\Models\Venta;
use App\Queries\Ventas\GetVentaById;
use App\Queries\Ventas\GetVentasRecientes;
use App\Services\Bot\BotContext;
use App\Services\Bot\BotFlow;
use App\Services\Bot\ConversationManager;
use App\Services\Bot\TelegramClient;
use Illuminate\Support\Str;

class ListarVentasFlow extends BotFlow
{
    private const POR_PAGINA = 5;

    private const ESTADOS = ['pendiente', 'completado', 'cancelado'];

    public function __construct(
        TelegramClient $telegram,
        ConversationManager $conversaciones,
        private GetVentasRecientes $getVentasRecientes,
        private GetVentaById $getVentaById,
    ) {
        parent::__construct($telegram, $conversaciones);
    }

    public function prefijo(): string
    {
        return 'ventas';
    }

    public function iniciar(BotContext $contexto): void
    {
        $this->mostrarListado($contexto, 1, null, false);
    }

    public function alRecibirCallback(BotContext $contexto, string $accion): void
    {
        $datos = $this->sesionActiva($contexto)?->datos ?? [];
        $pagina = max(1, (int) ($datos['pagina'] ?? 1));
        $estado = isset($datos['estado']) ? (string) $datos['estado'] : null;

        [$opcion, $parametro] = array_pad(explode(':', $accion, 2), 2, null);

        match ($opcion) {
            'list' => $this->mostrarListado($contexto, $pagina, $estado, true),
            'pag' => $this->mostrarListado($contexto, max(1, (int) $parametro), $estado, true),
            'f' => $this->mostrarListado($contexto, 1, $parametro === 'todas' ? null : $parametro, true),
            'v' => $this->mostrarDetalle($contexto, $parametro),
            default => parent::alRecibirCallback($contexto, $accion),
        };
    }

    private function mostrarListado(BotContext $contexto, int $pagina, ?string $estado, bool $reemplazar): void
    {
        $filtro = in_array($estado, self::ESTADOS, true) ? $estado : null;
        $ventas = $this->getVentasRecientes->handle(self::POR_PAGINA, $pagina, $filtro);

        if ($ventas->isEmpty() && $pagina > 1) {
            $this->mostrarListado($contexto, $pagina - 1, $filtro, $reemplazar);

            return;
        }

        $this->conversaciones->iniciar($contexto->canal, $contexto->externalId, $this->prefijo(), 'listado', [
            'pagina' => $ventas->currentPage(),
            'estado' => $filtro,
        ]);

        if ($ventas->isEmpty()) {
            $this->responder(
                $contexto,
                'No hay ventas para mostrar.',
                [[['text' => '🏠 Menú', 'callback_data' => 'menu:volver']]],
                $reemplazar
            );

            return;
        }

        $teclado = $ventas->getCollection()->map(fn (Venta $venta): array => [[
            'text' => Str::limit(
                $venta->numero_factura.' · '.$venta->cliente.' · '.$this->dinero($venta->total).' · '.$venta->estado,
                60
            ),
            'callback_data' => 'ventas:v:'.$venta->id,
        ]])->all();

        $navegacion = [];

        if ($ventas->currentPage() > 1) {
            $navegacion[] = [
                'text' => '⬅️ Anteriores',
                'callback_data' => 'ventas:pag:'.($ventas->currentPage() - 1),
            ];
        }

        if ($ventas->hasMorePages()) {
            $navegacion[] = [
                'text' => 'Siguientes ➡️',
                'callback_data' => 'ventas:pag:'.($ventas->currentPage() + 1),
            ];
        }

        if ($navegacion !== []) {
            $teclado[] = $navegacion;
        }

        $teclado[] = [
            ['text' => 'Todas', 'callback_data' => 'ventas:f:todas'],
            ['text' => 'Pendientes', 'callback_data' => 'ventas:f:pendiente'],
            ['text' => 'Completadas', 'callback_data' => 'ventas:f:completado'],
            ['text' => 'Canceladas', 'callback_data' => 'ventas:f:cancelado'],
        ];

        $teclado[] = [['text' => '🏠 Menú', 'callback_data' => 'menu:volver']];

        $titulo = '🧾 <b>Ventas</b> — página '.$ventas->currentPage().' de '.$ventas->lastPage();

        if ($filtro !== null) {
            $titulo .= ' · filtro: '.e($filtro);
        }

        $this->responder($contexto, $titulo, $teclado, $reemplazar);
    }

    private function mostrarDetalle(BotContext $contexto, ?string $id): void
    {
        $venta = $id !== null && ctype_digit($id) ? Venta::query()->with('cliente')->find((int) $id) : null;

        if ($venta === null) {
            $this->responder($contexto, 'Esa venta ya no existe.', [
                [['text' => '🏠 Menú', 'callback_data' => 'menu:volver']],
            ]);

            return;
        }

        $lineas = [
            '🧾 <b>'.e($venta->numero_factura).'</b>',
            'Cliente: '.e($venta->cliente->name ?? '—'),
            'Estado: '.e($venta->estado),
            'Método de pago: '.e($venta->metodo_pago ?? '—'),
            'Fecha: '.$venta->created_at->format('Y-m-d H:i'),
            '',
        ];

        foreach ($this->getVentaById->handle($venta->id) as $detalle) {
            $lineas[] = '• '.$detalle->cantidad.' × '.e($detalle->producto)
                .' ('.$this->dinero($detalle->precio_unitario).') = '.$this->dinero($detalle->total);
        }

        $lineas[] = '';
        $lineas[] = 'Total: <b>'.$this->dinero($venta->total).'</b>';

        $this->responder($contexto, implode("\n", $lineas), [
            [['text' => '⬅️ Volver al listado', 'callback_data' => 'ventas:list']],
            [['text' => '🏠 Menú', 'callback_data' => 'menu:volver']],
        ]);
    }
}
