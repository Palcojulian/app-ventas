<?php

namespace App\Console\Commands\Bot;

use App\Services\Bot\TelegramClient;
use Illuminate\Console\Command;

class DeleteTelegramWebhook extends Command
{
    protected $signature = 'bot:webhook:delete';

    protected $description = 'Elimina el webhook del bot de Telegram y habilita el polling';

    public function handle(TelegramClient $telegram): int
    {
        if (! $telegram->tokenConfigurado()) {
            $this->components->error('Configura TELEGRAM_BOT_TOKEN antes de eliminar el webhook.');

            return self::FAILURE;
        }

        if (! $telegram->deleteWebhook()) {
            $this->components->error('No se pudo eliminar el webhook. Revisa el log de la aplicación.');

            return self::FAILURE;
        }

        $this->components->info('Webhook eliminado. Ya puedes usar bot:polling.');

        return self::SUCCESS;
    }
}
