<?php

namespace App\Services\Bot;

use App\Exceptions\Bot\FotoProductoException;
use App\Models\Producto;
use App\Services\Productos\IdentificadorProductos;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;

class FotoProductoService
{
    private const FOTOS_POR_MINUTO = 15;

    public function __construct(
        private TelegramClient $telegram,
        private IdentificadorProductos $identificador,
    ) {}

    /**
     * Descarga la foto de Telegram y busca los productos que aparecen en ella. La foto no se guarda.
     *
     * @return Collection<int, Producto>
     *
     * @throws FotoProductoException
     */
    public function buscar(BotContext $contexto, string $fileId): Collection
    {
        if (! $this->identificador->configurado()) {
            throw new FotoProductoException('El reconocimiento por foto no está configurado.');
        }

        $clave = 'bot:fotos:'.$contexto->canal.':'.$contexto->externalId;

        if (RateLimiter::tooManyAttempts($clave, self::FOTOS_POR_MINUTO)) {
            throw new FotoProductoException('Enviaste muchas fotos seguidas. Espera un minuto.');
        }

        RateLimiter::hit($clave);
        $this->telegram->mostrarEscribiendo($contexto->chatId);

        $imagen = $this->telegram->descargarArchivo($fileId);

        if ($imagen === null) {
            throw new FotoProductoException('No pude descargar la foto.');
        }

        return $this->identificador->identificar($imagen)
            ?? throw new FotoProductoException('No pude analizar la foto en este momento.');
    }
}
