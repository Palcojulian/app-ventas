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
                ['text' => '📦 Consultar cantidad disponible', 'callback_data' => 'menu:stock'],
            ],
            [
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

    /**
     * @param  string|null  $aviso  Texto que reemplaza al saludo, ya escapado para HTML.
     */
    public function mostrar(BotContext $contexto, ?string $aviso = null): void
    {
        if ($aviso !== null) {
            $this->responder($contexto, $aviso."\n\n¿Qué deseas hacer?", self::teclado());

            return;
        }

        $this->responder(
            $contexto,
            'Hola, <b>'.e($contexto->usuario->name)."</b>. ¿Qué deseas hacer?\n\n"
                .'También puedes escribir directamente el nombre o código de un producto para ver su cantidad disponible, o enviar una foto del producto para venderlo.',
            self::teclado()
        );
    }
}
