<?php

namespace App\Services\Bot\Flows;

use App\Services\Bot\BotContext;
use App\Services\Bot\BotFlow;

class MenuFlow extends BotFlow
{
    /**
     * @return array<int, array<int, array{text: string, callback_data: string}>>
     */
    public static function teclado(): array
    {
        return [
            [
                ['text' => '📦 Consultar stock', 'callback_data' => 'menu:stock'],
                ['text' => '🧾 Ventas', 'callback_data' => 'menu:ventas'],
            ],
            [
                ['text' => '🛒 Registrar venta', 'callback_data' => 'menu:venta'],
            ],
            [
                ['text' => '❓ Ayuda', 'callback_data' => 'menu:ayuda'],
            ],
        ];
    }

    public function prefijo(): string
    {
        return 'menu';
    }

    public function iniciar(BotContext $contexto): void
    {
        $this->mostrar($contexto);
    }

    public function mostrar(BotContext $contexto): void
    {
        $this->responder(
            $contexto,
            'Hola, <b>'.e($contexto->usuario->name).'</b>. ¿Qué deseas hacer?',
            self::teclado()
        );
    }
}
