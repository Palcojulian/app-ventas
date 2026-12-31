<?php

namespace App\Services\Bot;

use App\Models\SesionBot;

abstract class BotFlow
{
    protected const MENSAJE_SIN_PRODUCTOS = "📭 Todavía no hay productos activos registrados.\n\n"
        .'Agrégalos en la sección <b>Productos</b> del cliente web y vuelve a intentarlo.';

    public function __construct(
        protected TelegramClient $telegram,
        protected ConversationManager $conversaciones,
    ) {}

    abstract public function prefijo(): string;

    abstract public function iniciar(BotContext $contexto): void;

    public function alRecibirTexto(BotContext $contexto, string $texto): void
    {
        $this->responder($contexto, 'No esperaba texto en este paso. Usa /menu para volver al menú principal.');
    }

    public function alRecibirFoto(BotContext $contexto, string $fileId): void
    {
        $this->responder($contexto, 'No esperaba una foto en este paso. Usa /menu para volver al menú principal.');
    }

    public function alRecibirCallback(BotContext $contexto, string $accion): void
    {
        $this->responder($contexto, 'Esta opción ya no está disponible. Usa /menu para volver al menú principal.');
    }

    /**
     * @param  array<int, array<int, array{text: string, callback_data: string}>>|null  $teclado
     */
    protected function responder(BotContext $contexto, string $texto, ?array $teclado = null, bool $reemplazar = false): void
    {
        $texto = $this->ajustarLongitud($texto);

        if ($reemplazar && $contexto->messageId !== null) {
            $this->telegram->editMessageText($contexto->chatId, $contexto->messageId, $texto, $teclado);

            return;
        }

        $this->telegram->sendMessage($contexto->chatId, $texto, $teclado);
    }

    /**
     * Recorta el texto respetando el límite de Telegram sin cortar etiquetas HTML.
     */
    private function ajustarLongitud(string $texto): string
    {
        if (mb_strlen($texto) <= 4000) {
            return $texto;
        }

        $corte = mb_strrpos(mb_substr($texto, 0, 3950), "\n");

        return ($corte === false ? mb_substr($texto, 0, 3950) : mb_substr($texto, 0, $corte))."\n…";
    }

    protected function sesionActiva(BotContext $contexto): ?SesionBot
    {
        $sesion = $this->conversaciones->obtener($contexto->canal, $contexto->externalId);

        return $sesion !== null && $sesion->flujo === $this->prefijo() ? $sesion : null;
    }

    protected function dinero(float|int|string $valor): string
    {
        return '$'.number_format((float) $valor, 2, '.', ',');
    }
}
