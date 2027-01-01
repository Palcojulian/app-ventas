<?php

namespace App\Services\Bot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class TelegramClient
{
    /** @var array<string, string> Comandos que Telegram muestra en el botón de menú del chat. */
    public const COMANDOS = [
        'menu' => 'Ver el menú principal',
        'stock' => 'Consultar la cantidad disponible de un producto',
        'venta' => 'Registrar una venta',
        'ventas' => 'Ver las ventas recientes',
        'cancelar' => 'Cancelar la operación en curso',
        'ayuda' => 'Ver qué puedo hacer',
    ];

    private const TIMEOUT = 10;

    public function tokenConfigurado(): bool
    {
        $token = config('services.telegram.token');

        return is_string($token) && $token !== '';
    }

    /**
     * @param  array<int, array<int, array{text: string, callback_data: string}>>|null  $teclado
     */
    public function sendMessage(string $chatId, string $text, ?array $teclado = null): bool
    {
        return $this->llamar('sendMessage', array_filter([
            'chat_id' => $chatId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
            'reply_markup' => $teclado === null ? null : ['inline_keyboard' => $teclado],
        ], fn (mixed $valor): bool => $valor !== null)) !== null;
    }

    /**
     * @param  array<int, array<int, array{text: string, callback_data: string}>>|null  $teclado
     */
    public function editMessageText(string $chatId, int $messageId, string $text, ?array $teclado = null): bool
    {
        return $this->llamar('editMessageText', array_filter([
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
            'reply_markup' => $teclado === null ? null : ['inline_keyboard' => $teclado],
        ], fn (mixed $valor): bool => $valor !== null), nivel: 'debug') !== null;
    }

    public function answerCallbackQuery(string $callbackQueryId, ?string $texto = null): bool
    {
        return $this->llamar('answerCallbackQuery', array_filter([
            'callback_query_id' => $callbackQueryId,
            'text' => $texto,
        ], fn (mixed $valor): bool => $valor !== null)) !== null;
    }

    public function mostrarEscribiendo(string $chatId): bool
    {
        return $this->llamar('sendChatAction', ['chat_id' => $chatId, 'action' => 'typing'], 5, 'debug') !== null;
    }

    /**
     * Devuelve el contenido del archivo, o null si no se pudo descargar.
     */
    public function descargarArchivo(string $fileId): ?string
    {
        $ruta = $this->llamar('getFile', ['file_id' => $fileId])['file_path'] ?? null;

        if (! is_string($ruta) || $ruta === '') {
            return null;
        }

        try {
            $respuesta = Http::timeout(self::TIMEOUT)->get($this->baseUrl('/file').'/'.$ruta);
        } catch (ConnectionException) {
            Log::error('No se pudo descargar un archivo de Telegram.');

            return null;
        }

        if ($respuesta->failed() || $respuesta->body() === '') {
            Log::error('No se pudo descargar un archivo de Telegram.', ['status' => $respuesta->status()]);

            return null;
        }

        return $respuesta->body();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getUpdates(int $offset, int $timeout): array
    {
        $resultado = $this->llamar('getUpdates', [
            'offset' => $offset,
            'timeout' => $timeout,
            'allowed_updates' => ['message', 'callback_query'],
        ], $timeout + 10);

        return $resultado === null ? [] : array_values($resultado);
    }

    /**
     * Publica los comandos en el botón de menú que Telegram muestra junto al campo de texto.
     */
    public function publicarComandos(): bool
    {
        return $this->llamar('setMyCommands', [
            'commands' => array_map(
                fn (string $comando, string $descripcion): array => [
                    'command' => $comando,
                    'description' => $descripcion,
                ],
                array_keys(self::COMANDOS),
                self::COMANDOS
            ),
            'scope' => ['type' => 'all_private_chats'],
        ]) !== null;
    }

    public function setWebhook(string $url, string $secreto, bool $descartarPendientes = false): bool
    {
        return $this->llamar('setWebhook', [
            'url' => $url,
            'secret_token' => $secreto,
            'allowed_updates' => ['message', 'callback_query'],
            'drop_pending_updates' => $descartarPendientes,
        ]) !== null;
    }

    public function deleteWebhook(): bool
    {
        return $this->llamar('deleteWebhook') !== null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<mixed>|null
     */
    private function llamar(string $metodo, array $payload = [], int $timeout = self::TIMEOUT, string $nivel = 'error'): ?array
    {
        if (! $this->tokenConfigurado()) {
            throw new RuntimeException('El token del bot de Telegram no está configurado (TELEGRAM_BOT_TOKEN).');
        }

        try {
            $respuesta = Http::baseUrl($this->baseUrl())
                ->timeout($timeout)
                ->asJson()
                ->post($metodo, $payload);
        } catch (ConnectionException) {
            Log::log($nivel, 'No se pudo conectar con la API de Telegram.', ['metodo' => $metodo]);

            return null;
        }

        if ($respuesta->failed() || ! $respuesta->json('ok')) {
            Log::log($nivel, 'La API de Telegram devolvió un error.', [
                'metodo' => $metodo,
                'status' => $respuesta->status(),
                'descripcion' => $respuesta->json('description'),
            ]);

            return null;
        }

        $resultado = $respuesta->json('result');

        return is_array($resultado) ? $resultado : [];
    }

    private function baseUrl(string $seccion = ''): string
    {
        return rtrim((string) config('services.telegram.api_url', 'https://api.telegram.org'), '/')
            .$seccion.'/bot'.config('services.telegram.token');
    }
}
